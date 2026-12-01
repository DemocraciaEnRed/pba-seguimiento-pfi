<?php

namespace Tests\Feature;

use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Bridge\Mailgun\Transport\MailgunHttpTransport;
use Tests\TestCase;

class MailgunTransportTest extends TestCase
{
    public function test_mailgun_transport_can_be_created_without_sending_email(): void
    {
        config([
            'mail.default' => 'mailgun',
            'services.mailgun' => [
                'domain' => 'mail.example.com',
                'secret' => 'test-api-key',
                'endpoint' => 'api.mailgun.net',
            ],
        ]);

        $mailer = Mail::mailer();

        $this->assertInstanceOf(Mailer::class, $mailer);
        $this->assertInstanceOf(MailgunHttpTransport::class, $mailer->getSymfonyTransport());
    }
}
