<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Enums\ListingStatus;
use App\Enums\TicketCategory;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Booking;
use App\Models\Listing;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Models\Wishlist;
use App\Services\Reviews\ReviewService;
use App\Services\Support\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Saved places, reviews, support tickets and trip documents for the guest app. */
class GuestController extends Controller
{
    // ── Saved places ─────────────────────────────────────────────────────────

    public function wishlist(Request $request): AnonymousResourceCollection
    {
        return ListingResource::collection(
            Listing::query()
                ->whereIn('id', $request->user()->wishlists()->select('listing_id'))
                ->with(['photos', 'host.hostProfile'])
                ->get()
        );
    }

    public function wishlistIds(Request $request): JsonResponse
    {
        return response()->json([
            'ids' => Listing::query()
                ->whereIn('id', $request->user()->wishlists()->select('listing_id'))
                ->pluck('public_id')->values(),
        ]);
    }

    public function toggleWishlist(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);

        $existing = Wishlist::query()
            ->where('user_id', $request->user()->id)
            ->where('listing_id', $listing->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return response()->json(['saved' => false]);
        }

        Wishlist::query()->create(['user_id' => $request->user()->id, 'listing_id' => $listing->id]);

        return response()->json(['saved' => true]);
    }

    // ── Reviews ──────────────────────────────────────────────────────────────

    public function storeReview(Request $request, Booking $booking, ReviewService $reviews): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'cleanliness' => ['nullable', 'integer', 'min:1', 'max:5'],
            'accuracy' => ['nullable', 'integer', 'min:1', 'max:5'],
            'check_in' => ['nullable', 'integer', 'min:1', 'max:5'],
            'communication' => ['nullable', 'integer', 'min:1', 'max:5'],
            'location' => ['nullable', 'integer', 'min:1', 'max:5'],
            'value' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:20', 'max:2000'],
            'private_feedback' => ['nullable', 'string', 'max:2000'],
        ], [
            'comment.min' => 'Please write a couple of sentences, so it is useful to the next guest.',
        ]);

        abort_unless($reviews->canReview($booking, $request->user()), 403, 'This stay cannot be reviewed.');

        try {
            $review = $reviews->create($booking, $request->user(), $data);
        } catch (EscrowException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(MetaController::presentReview($review->load('author')), 201);
    }

    // ── Trip documents ───────────────────────────────────────────────────────

    /** Short-lived signed links the app opens in a browser view: trip sheet, invoices, calendar file. */
    public function documents(Request $request, Booking $booking): JsonResponse
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);
        $expires = now()->addMinutes(30);

        return response()->json([
            'trip_sheet' => URL::temporarySignedRoute('signed.trip-sheet', $expires, ['booking' => $booking->reference]),
            'calendar' => URL::temporarySignedRoute('signed.trip-calendar', $expires, ['booking' => $booking->reference]),
            'invoices' => $booking->invoices()->get()->map(fn ($invoice) => [
                'number' => $invoice->number,
                'type' => $invoice->type->value ?? (string) $invoice->type,
                'total_minor' => $invoice->total_minor,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'url' => URL::temporarySignedRoute('signed.invoice', $expires, ['invoice' => $invoice->number]),
            ])->values(),
        ]);
    }

    // ── Support tickets ──────────────────────────────────────────────────────

    public function tickets(Request $request): JsonResponse
    {
        return response()->json([
            'data' => SupportTicket::query()
                ->where('user_id', $request->user()->id)
                ->with('booking:id,reference')
                ->latest()
                ->get()
                ->map(fn (SupportTicket $t) => $this->presentTicket($t))
                ->values(),
        ]);
    }

    public function storeTicket(Request $request, TicketService $tickets): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'subject' => ['required', 'string', 'min:5', 'max:160'],
            'body' => ['required', 'string', 'min:20', 'max:5000'],
            'booking_reference' => ['nullable', 'string', 'max:40'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,heic'],
        ], [
            'body.min' => 'Please describe what happened, so we do not have to ask twice.',
        ]);

        if (! empty($data['booking_reference'])) {
            $booking = Booking::query()
                ->where('reference', $data['booking_reference'])
                ->where(fn ($q) => $q->where('customer_id', $request->user()->id)->orWhere('host_id', $request->user()->id))
                ->firstOrFail();
            $data['booking_id'] = $booking->id;
        }

        $ticket = $tickets->open($request->user(), $data, $request->file('files') ?? []);

        return response()->json($this->presentTicket($ticket->fresh(), withMessages: true), 201);
    }

    public function showTicket(Request $request, SupportTicket $ticket): JsonResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        return response()->json($this->presentTicket($ticket, withMessages: true));
    }

    public function replyTicket(Request $request, SupportTicket $ticket, TicketService $tickets): JsonResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,heic'],
        ]);

        $tickets->reply($ticket, $request->user(), $data['body'], $request->file('files') ?? []);

        return response()->json($this->presentTicket($ticket->fresh(), withMessages: true));
    }

    public function ticketAttachment(Request $request, TicketAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->message->ticket->user_id === $request->user()->id, 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }

    private function presentTicket(SupportTicket $t, bool $withMessages = false): array
    {
        $out = [
            'id' => $t->id,
            'reference' => $t->reference,
            'category' => $t->category->value,
            'category_label' => $t->category->label(),
            'subject' => $t->subject,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'booking_reference' => $t->booking?->reference,
            'last_reply_at' => $t->last_reply_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];

        if ($withMessages) {
            $t->load(['publicMessages.sender:id,name', 'publicMessages.attachments']);
            $out['messages'] = $t->publicMessages->map(fn ($m) => [
                'id' => $m->id,
                'body' => $m->body,
                'is_staff' => $m->is_staff,
                'sender' => $m->is_staff ? 'UrbanBnB support' : ($m->sender?->name ?? 'You'),
                'created_at' => $m->created_at?->toIso8601String(),
                'attachments' => $m->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'name' => $a->original_name,
                    'mime' => $a->mime,
                    'size_bytes' => $a->size_bytes,
                    'url' => route('api.tickets.attachment', $a),
                ])->values(),
            ])->values();
        }

        return $out;
    }
}
