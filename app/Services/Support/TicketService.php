<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class TicketService
{
    /** @param list<UploadedFile> $files */
    public function open(User $user, array $data, array $files = []): SupportTicket
    {
        $category = TicketCategory::from($data['category']);

        return DB::transaction(function () use ($user, $data, $files, $category) {
            $ticket = SupportTicket::query()->create([
                'reference' => $this->nextReference(),
                'user_id' => $user->id,
                'booking_id' => $data['booking_id'] ?? null,
                'category' => $category,
                'subject' => $data['subject'],
                'priority' => $category->defaultPriority(),
                'status' => TicketStatus::Open,
                'awaiting_staff' => true,
                'last_reply_at' => now(),
            ]);

            $this->reply($ticket, $user, $data['body'], files: $files, isStaff: false);

            return $ticket;
        });
    }

    /** @param list<UploadedFile> $files */
    public function reply(
        SupportTicket $ticket,
        ?User $sender,
        string $body,
        array $files = [],
        bool $isStaff = false,
        bool $isInternal = false,
    ): TicketMessage {
        return DB::transaction(function () use ($ticket, $sender, $body, $files, $isStaff, $isInternal) {
            $message = $ticket->messages()->create([
                'sender_id' => $sender?->id,
                'body' => trim($body),
                'is_staff' => $isStaff,
                'is_internal' => $isInternal,
            ]);

            foreach ($files as $file) {
                // Evidence can be a photo of a room or a bank statement, so it
                // goes on the private disk and is streamed through a controller.
                $message->attachments()->create([
                    'path' => $file->store('tickets/'.$ticket->id, 'local'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 180),
                    'mime' => $file->getClientMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            }

            // An internal note changes nothing about who owes a reply.
            if (! $isInternal) {
                $updates = ['last_reply_at' => now(), 'awaiting_staff' => ! $isStaff];

                if ($isStaff && $ticket->first_responded_at === null) {
                    $updates['first_responded_at'] = now();
                }

                if ($isStaff && $ticket->status === TicketStatus::Open) {
                    $updates['status'] = TicketStatus::Investigating;
                }

                // A customer replying to something we closed reopens it.
                if (! $isStaff && in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
                    $updates['status'] = TicketStatus::Reopened;
                    $updates['resolved_at'] = null;
                }

                $ticket->forceFill($updates)->save();
            }

            return $message;
        });
    }

    public function setStatus(SupportTicket $ticket, TicketStatus $status, ?User $staff = null): SupportTicket
    {
        \App\Support\Audit::record('ticket.status_changed', $ticket,
            old: ['status' => $ticket->status->value], new: ['status' => $status->value]);

        $ticket->forceFill([
            'status' => $status,
            'resolved_at' => in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true) ? now() : null,
            'awaiting_staff' => $status->isOpen() && $ticket->awaiting_staff,
            'assigned_to' => $ticket->assigned_to ?? $staff?->id,
        ])->save();

        return $ticket;
    }

    /** Gapless per year, locked so two tickets cannot take the same number. */
    private function nextReference(): string
    {
        $year = now()->year;

        return DB::transaction(function () use ($year) {
            $last = SupportTicket::query()
                ->where('reference', 'like', "TKT-{$year}-%")
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('reference');

            $next = $last ? ((int) substr($last, -6)) + 1 : 1;

            return sprintf('TKT-%d-%06d', $year, $next);
        });
    }
}
