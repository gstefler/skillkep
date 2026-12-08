<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\Portals;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeWithPasswordNotification extends Notification
{
    use Queueable;

    /**
     * @param  string|null  $password  Null for Microsoft 365 / Google users,
     *                                 who sign in with their company account.
     */
    public function __construct(
        public ?string $password,
        public bool $isReset = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $app = config('app.name');
        $loginUrl = app(Portals::class)->loginUrlFor($notifiable);

        $mail = (new MailMessage)
            ->subject($this->isReset ? "Új jelszó a(z) {$app} rendszerhez" : "Üdvözöljük a(z) {$app} rendszerben")
            ->greeting("Tisztelt {$notifiable->name}!")
            ->line($this->isReset
                ? 'Az adminisztrátor új jelszót állított be a fiókjához.'
                : "A szervezete fiókot hozott létre Önnek a(z) {$app} rendszerben.")
            ->line("Belépési cím: {$loginUrl}")
            ->line("E-mail-cím: {$notifiable->email}");

        if ($this->password === null) {
            return $mail
                ->line("A belépéshez használja a céges {$notifiable->loginMethod()->label()} fiókját, külön jelszó nem kell.")
                ->action('Bejelentkezés', $loginUrl);
        }

        return $mail
            ->line("Ideiglenes jelszó: {$this->password}")
            ->action('Bejelentkezés', $loginUrl)
            ->line('Az első belépés után kérjük, módosítsa a jelszavát.');
    }
}
