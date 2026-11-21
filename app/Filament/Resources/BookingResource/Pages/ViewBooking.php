<?php

namespace App\Filament\Resources\BookingResource\Pages;

use App\Filament\Resources\BookingResource;
use App\Models\AuditLog;
use App\Models\Booking;
use Filament\Resources\Pages\Page;

class ViewBooking extends Page
{
    protected static string $resource = BookingResource::class;

    protected static string $view = 'filament.pages.booking-timeline';

    public $record;

    public array $events = [];

    public function mount($record): void
    {
        $this->record = Booking::query()
            ->with([
                'listing', 'customer', 'host', 'escrowTransaction.events',
                'invoices', 'review', 'disputes', 'messageThread.messages',
            ])
            // Links are built from the route key (the "UB-…" reference); older
            // links used the numeric id. Accept both instead of a 404.
            ->where(fn ($query) => $query->where('reference', (string) $record)
                ->when(ctype_digit((string) $record), fn ($q) => $q->orWhere('id', (int) $record)))
            ->firstOrFail();

        $this->events = $this->buildTimeline($this->record);
        $this->terms = $this->buildTerms($this->record);
    }

    /** @var array<string, string|null> what the guest agreed to, in words support can read out */
    public array $terms = [];

    /**
     * The terms this booking was made under, plus what a cancellation would
     * pay back right now. Uses BookingService::cancellationPreview, the same
     * calculation the guest sees, so support and guest always agree.
     *
     * @return array<string, string|null>
     */
    private function buildTerms(Booking $booking): array
    {
        $inr = fn (int $minor) => '₹'.number_format($minor / 100, 2);
        $policy = (string) ($booking->cancellation_policy ?: 'platform');
        $escrow = $booking->escrowTransaction;

        $terms = [
            'room' => $booking->unit_id
                ? (\App\Models\ListingUnit::query()->find($booking->unit_id)?->name ?? 'Room #'.$booking->unit_id)
                : 'Whole place',
            'policy' => (config("cancellation.policies.{$policy}.label") ?? $policy)
                .' — '.(config("cancellation.policies.{$policy}.summary") ?? ''),
            'extra_guests' => ($booking->extra_guest_fee_minor ?? 0) > 0
                ? $inr((int) $booking->extra_guest_fee_minor).' extra-guest charge included'
                : null,
            'deposit' => null,
            'refund_now' => null,
            'refunded' => $booking->cancellation_refund_minor !== null
                ? $inr((int) $booking->cancellation_refund_minor).' refunded on cancellation'
                : null,
        ];

        if ($escrow && $escrow->deposit_minor > 0) {
            $terms['deposit'] = $inr($escrow->deposit_minor).' — '
                .\App\Filament\Resources\SecurityDepositResource::statusLabel($escrow->deposit_status)
                .($escrow->deposit_claim_minor ? ', host claimed '.$inr($escrow->deposit_claim_minor) : '');
        }

        $cancellable = in_array($booking->status, [\App\Enums\BookingStatus::Requested, \App\Enums\BookingStatus::Confirmed], true);
        if ($cancellable && $escrow && $booking->scheduled_arrival_at) {
            try {
                $preview = app(\App\Services\BookingService::class)->cancellationPreview($booking);
                $terms['refund_now'] = $inr((int) $preview['refund_minor']).' ('.intdiv((int) $preview['bps'], 100).'% of the stay)';
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $terms;
    }

    public function getTitle(): string
    {
        return $this->record->reference;
    }

    /**
     * One ordered story from every source that touched this booking: the
     * booking's own timestamps, the escrow event chain, invoices, messages,
     * the review, the dispute, and anything staff did.
     *
     * @return list<array{at: \Illuminate\Support\Carbon, title: string, detail: ?string, kind: string}>
     */
    private function buildTimeline(Booking $booking): array
    {
        $events = [];

        $add = function (?\DateTimeInterface $at, string $title, ?string $detail = null, string $kind = 'booking') use (&$events) {
            if ($at !== null) {
                $events[] = ['at' => \Illuminate\Support\Carbon::parse($at), 'title' => $title,
                    'detail' => $detail, 'kind' => $kind];
            }
        };

        $add($booking->created_at, 'Booking created',
            $booking->guests_count.' guests, '.$booking->nights.' nights, ₹'
                .number_format($booking->total_price_minor / 100, 2));
        $add($booking->approved_at, 'Host confirmed');
        $add($booking->declined_at ?? null, 'Host declined', $booking->cancellation_reason);
        $add($booking->checked_in_at ?? null, 'Guest checked in');
        $add($booking->completed_at ?? null, 'Stay completed');
        $add($booking->cancelled_at ?? null, 'Cancelled', $booking->cancellation_reason);

        foreach ($booking->escrowTransaction?->events ?? [] as $event) {
            // escrow_events stores the step as `event` and the free text as `note`.
            $add($event->created_at, 'Payment: '.str($event->event)->replace('_', ' ')->headline(),
                $event->note, 'money');
        }

        foreach ($booking->invoices as $invoice) {
            $add($invoice->created_at, $invoice->type->label().' '.$invoice->number,
                '₹'.number_format($invoice->total_minor / 100, 2), 'money');
        }

        if ($thread = $booking->messageThread) {
            $first = $thread->messages->first();
            $add($first?->created_at, 'Conversation started',
                $thread->messages->count().' messages', 'message');

            foreach ($thread->messages->filter(fn ($m) => ! empty($m->flags)) as $flagged) {
                $add($flagged->created_at, 'Message flagged',
                    collect($flagged->flags)->map(fn ($f) => str($f)->headline())->join(', '), 'risk');
            }
        }

        $add($booking->review?->created_at, 'Guest reviewed',
            $booking->review ? $booking->review->rating.' stars' : null, 'review');

        foreach ($booking->disputes as $dispute) {
            $add($dispute->created_at, 'Dispute raised '.$dispute->reference,
                str($dispute->reason_code)->replace('_', ' ')->headline()->toString(), 'risk');
            $add($dispute->resolved_at, 'Dispute resolved '.$dispute->reference,
                $dispute->resolution_notes, 'risk');
        }

        foreach (AuditLog::query()
            ->where('entity_label', $booking->reference)
            ->orWhere(fn ($query) => $query->where('entity_type', Booking::class)
                ->where('entity_id', $booking->id))
            ->with('actor')->get() as $entry) {
            $add($entry->created_at, 'Staff: '.$entry->label(),
                ($entry->actor?->name ?? 'System').($entry->reason ? ' — '.$entry->reason : ''), 'staff');
        }

        usort($events, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        return $events;
    }
}
