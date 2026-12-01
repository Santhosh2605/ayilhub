<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as Notifier;
use Throwable;

class BackupFailed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $subject,
        public readonly string $summary,
        public readonly string $detail,
    ) {}

    /**
     * Alert every active administrator.
     *
     * Delivery must never take the calling job down with it — on an internal
     * network the mail relay may simply not be reachable — so failures here
     * are logged and swallowed.
     */
    public static function notifyAdministrators(string $subject, string $summary, string $detail): void
    {
        $notification = new self($subject, $summary, $detail);

        Log::error("[backup] {$subject}: {$summary}", ['detail' => $detail]);

        try {
            $admins = User::where('role', 'administrator')->where('is_active', true)->get();

            if ($admins->isNotEmpty()) {
                Notifier::send($admins, $notification);
            }
        } catch (Throwable $e) {
            Log::warning('Could not deliver backup alert', ['error' => $e->getMessage()]);
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject('[AyilArc] '.$this->subject)
            ->greeting('Backup alert')
            ->line($this->summary)
            ->line('Details: '.$this->detail)
            ->line('Check Administration → Backups for the full history.')
            ->salutation('— AyilArc on '.config('archhub.portal_url'));
    }
}
