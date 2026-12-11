<?php

namespace App\Providers;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Embed the logo and food icons in every outgoing email
        // (referenced in the header as cid:<name>)
        Event::listen(MessageSending::class, function (MessageSending $event) {
            $images = [
                'canteenhub-logo' => 'canteenhub-logo.png',
                'mail-burger'     => 'mail-burger.png',
                'mail-cup'        => 'mail-cup.png',
                'mail-fries'      => 'mail-fries.png',
            ];

            foreach ($images as $cid => $file) {
                // Skip the logo if a public MAIL_LOGO_URL is configured
                if ($cid === 'canteenhub-logo' && config('app.mail_logo')) {
                    continue;
                }

                $path = public_path('images/' . $file);

                if (file_exists($path)) {
                    $event->message->embedFromPath($path, $cid, 'image/png');
                }
            }
        });
    }
}