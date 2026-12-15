<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

class MicrosoftGraphTransport extends AbstractTransport
{
    public function __construct(
        protected string $tenantId,
        protected string $clientId,
        protected string $clientSecret,
        protected string $senderEmail,
        protected bool $saveToSentItems = false,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->tenantId === '' || $this->clientId === '' || $this->clientSecret === '' || $this->senderEmail === '') {
            throw new \RuntimeException(
                'Microsoft Graph mail transport is not fully configured. Please set MS_GRAPH_TENANT_ID, MS_GRAPH_CLIENT_ID, MS_GRAPH_CLIENT_SECRET, and MS_GRAPH_SENDER_EMAIL.'
            );
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $token = $this->getAccessToken();

        $payload = [
            'message' => $this->buildGraphMessage($email),
            'saveToSentItems' => $this->saveToSentItems,
        ];

        $endpoint = 'https://graph.microsoft.com/v1.0/users/' . rawurlencode($this->senderEmail) . '/sendMail';

        $response = Http::withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($endpoint, $payload);

        if ($response->failed()) {
            $errMsg = $response->json('error.message') ?? $response->body();
            throw new \RuntimeException("Microsoft Graph sendMail failed ({$response->status()}): {$errMsg}");
        }
    }

    protected function getAccessToken(): string
    {
        $cacheKey = 'ms_graph_mail_token:' . sha1($this->tenantId . '|' . $this->clientId);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode($this->tenantId) . '/oauth2/v2.0/token';

        $response = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post($tokenUrl, [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]);

        if ($response->failed()) {
            $errDesc = $response->json('error_description') ?? $response->json('error') ?? $response->body();
            throw new \RuntimeException("Microsoft Graph OAuth token request failed ({$response->status()}): {$errDesc}");
        }

        $accessToken = (string) $response->json('access_token', '');
        if ($accessToken === '') {
            throw new \RuntimeException('Microsoft Graph OAuth response did not include an access_token.');
        }

        $expiresIn = (int) $response->json('expires_in', 3600);
        $ttlSeconds = max(60, $expiresIn - 120);
        Cache::put($cacheKey, $accessToken, now()->addSeconds($ttlSeconds));

        return $accessToken;
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildGraphMessage(Email $email): array
    {
        $htmlBody = $email->getHtmlBody();
        $textBody = $email->getTextBody();

        $graphMessage = [
            'subject' => (string) ($email->getSubject() ?? ''),
            'body' => [
                'contentType' => $htmlBody !== null ? 'HTML' : 'Text',
                'content' => (string) ($htmlBody ?? $textBody ?? ''),
            ],
            'toRecipients' => $this->mapRecipients($email->getTo()),
        ];

        $cc = $this->mapRecipients($email->getCc());
        if (!empty($cc)) {
            $graphMessage['ccRecipients'] = $cc;
        }

        $bcc = $this->mapRecipients($email->getBcc());
        if (!empty($bcc)) {
            $graphMessage['bccRecipients'] = $bcc;
        }

        $replyTo = $this->mapRecipients($email->getReplyTo());
        if (!empty($replyTo)) {
            $graphMessage['replyTo'] = $replyTo;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $attachment) {
            $attachments[] = [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $attachment->getFilename() ?: 'attachment',
                'contentType' => $attachment->getMediaType() . '/' . $attachment->getMediaSubtype(),
                'contentBytes' => base64_encode($attachment->getBody()),
            ];
        }
        if (!empty($attachments)) {
            $graphMessage['attachments'] = $attachments;
        }

        return $graphMessage;
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array{emailAddress: array{address: string, name?: string}}>
     */
    protected function mapRecipients(array $addresses): array
    {
        return array_values(array_map(static function (Address $addr): array {
            $entry = ['address' => $addr->getAddress()];
            if ($addr->getName() !== '') {
                $entry['name'] = $addr->getName();
            }

            return ['emailAddress' => $entry];
        }, $addresses));
    }

    public function __toString(): string
    {
        return 'microsoft_graph';
    }
}
