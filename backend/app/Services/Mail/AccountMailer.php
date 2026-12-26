<?php

namespace App\Services\Mail;

use App\Enums\EmailDeliveryStatus;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Notifications\AccountNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * The only way account emails leave the CRM. It sends straight away, without a queue, never throws,
 * and records the result so administrators can see it.
 */
class AccountMailer
{
    public function __construct(private readonly MailSettings $settings)
    {
    }

    public function send(User $user, AccountNotification $notification): EmailDelivery
    {
        return $this->deliver($user->email, $notification, $user, fn () => $user->notify($notification));
    }

    public function sendTo(string $address, AccountNotification $notification): EmailDelivery
    {
        return $this->deliver($address, $notification, null, fn () => Notification::route('mail', $address)->notify($notification));
    }

    private function deliver(string $recipient, AccountNotification $notification, ?User $user, callable $send): EmailDelivery
    {
        $status = EmailDeliveryStatus::Accepted;
        $error = null;

        if (! $this->settings->delivers()) {
            $status = EmailDeliveryStatus::NotSent;
            $error = 'Email sending is not set up, so nothing was sent.';
        }

        // The log mailer would write working invitation and reset links into the log file, so it is used only in tests.
        if ($status === EmailDeliveryStatus::Accepted || app()->environment('testing')) {
            try {
                $send();
            } catch (Throwable $e) {
                $status = EmailDeliveryStatus::Failed;
                $error = MailFailure::describe($e);
                Log::warning('Account email failed.', ['type' => $notification->type(), 'user_id' => $user?->id, 'reason' => $error]);
            }
        }

        $delivery = new EmailDelivery([
            'user_id' => $user?->id,
            'organization_id' => $user?->organization_id,
            'type' => $notification->type(),
            'recipient' => $recipient,
            'status' => $status,
            'error' => $error,
        ]);
        if ($this->settings->ready()) {
            $delivery->save();
        }

        return $delivery;
    }
}
