<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use ServerPulse\ServerPulse\Models\Alert;

class AlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const string TRIGGERED = 'triggered';

    public const string ESCALATED = 'escalated';

    public const string REMINDER = 'reminder';

    public const string RESOLVED = 'resolved';

    public function __construct(
        public readonly Alert $alert,
        public readonly string $state,
    ) {}

    /**
     * Deliver through every channel the on-demand notifiable was routed to.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable
            ? array_map(strval(...), array_keys($notifiable->routes))
            : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->alert;
        $metric = $this->label($alert->metric);
        $value = $this->format($alert->metric, $alert->actual_value);
        $threshold = $this->format($alert->metric, $alert->threshold);

        $message = (new MailMessage)->subject($this->subject());

        if ($this->state === self::RESOLVED) {
            return $message
                ->success()
                ->line("{$metric} on {$alert->server_id} is back below its warning threshold.")
                ->line('The alert was open since '.$alert->triggered_at->toDayDateTimeString().'.');
        }

        if ($alert->severity === Alert::CRITICAL) {
            $message->error();
        }

        return $message
            ->line("{$metric} on {$alert->server_id} is {$value}, above the {$alert->severity} threshold of {$threshold}.")
            ->line('Triggered '.$alert->triggered_at->toDayDateTimeString().'.')
            ->when(
                $this->state === self::REMINDER,
                fn (MailMessage $mail): MailMessage => $mail->line('This alert is still active.'),
            );
    }

    public function subject(): string
    {
        $alert = $this->alert;
        $metric = $this->label($alert->metric);

        return match ($this->state) {
            self::RESOLVED => "[Resolved] {$metric} on {$alert->server_id}",
            self::REMINDER => '[Still '.ucfirst($alert->severity)."] {$metric} on {$alert->server_id}",
            default => '['.ucfirst($alert->severity)."] {$metric} on {$alert->server_id} at ".$this->format($alert->metric, $alert->actual_value),
        };
    }

    private function label(string $metric): string
    {
        return match ($metric) {
            'cpu' => 'CPU usage',
            'memory' => 'Memory usage',
            'disk' => 'Disk usage',
            'load' => 'Load average',
            'error_rate' => 'HTTP error rate',
            default => ucfirst($metric),
        };
    }

    private function format(string $metric, float $value): string
    {
        return $metric === 'load' ? number_format($value, 2) : number_format($value, 1).'%';
    }
}
