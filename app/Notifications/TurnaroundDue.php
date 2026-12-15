<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An account opening request reaches its SBP turnaround due date today (#325), shown in the top bar bell with a link
 * to the form. Sent to whoever must act on it now and to the desk managers.
 */
final class TurnaroundDue extends Notification
{
    use Queueable;

    /**
     * @param  array{event: string, title: string, message: string, request_id: string, request_number: string|null, customer_name: string|null, due_on: string, stage_name: string|null, url: string}  $data
     */
    public function __construct(public readonly array $data) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
