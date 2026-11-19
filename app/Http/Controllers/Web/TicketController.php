<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\TicketAttachment;
use App\Services\Support\TicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request): View
    {
        return view('tickets.index', [
            'tickets' => SupportTicket::query()
                ->where('user_id', $request->user()->id)
                ->with('booking')
                ->latest()
                ->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('tickets.create', [
            'categories' => TicketCategory::cases(),
            'bookings' => $request->user()->bookings()->with('listing')->latest()->limit(20)->get(),
            'selected' => $request->query('booking'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'subject' => ['required', 'string', 'min:5', 'max:160'],
            'body' => ['required', 'string', 'min:20', 'max:5000'],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')
                ->where('customer_id', $request->user()->id)],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,heic'],
        ], [
            'body.min' => 'Please describe what happened, so we do not have to ask twice.',
            'files.*.max' => 'Each file must be under 10 MB.',
        ]);

        $ticket = $this->tickets->open($request->user(), $data, $request->file('files') ?? []);

        return redirect()->route('tickets.show', $ticket)
            ->with('status', 'Ticket '.$ticket->reference.' is open. We usually reply within a few hours.');
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        return view('tickets.show', [
            'ticket' => $ticket->load(['publicMessages.sender', 'publicMessages.attachments', 'booking']),
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        abort_unless($ticket->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,heic'],
        ]);

        $this->tickets->reply($ticket, $request->user(), $data['body'], $request->file('files') ?? []);

        return back()->with('status', 'Sent.');
    }

    /** Attachments never sit on the public disk: they can be bank statements. */
    public function attachment(Request $request, TicketAttachment $attachment): StreamedResponse
    {
        $ticket = $attachment->message->ticket;

        abort_unless(
            $ticket->user_id === $request->user()->id || $request->user()->isAdmin(),
            403,
        );

        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name);
    }
}
