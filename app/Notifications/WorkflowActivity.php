<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * One workflow event, shown in the top bar bell: what happened, to which form, who did it, and a link to the form.
 */
final class WorkflowActivity extends Notification
{
    use Queueable;

    /**
     * @param  array{event: string, action: string|null, title: string, message: string, request_id: string, request_number: string|null, customer_name: string|null, actor_name: string|null, stage_key: string|null, stage_name: string|null, instance_id: int, reason: string|null, url: string}  $data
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
