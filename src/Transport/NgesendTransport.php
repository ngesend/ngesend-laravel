<?php

declare(strict_types=1);

namespace Ngesend\Laravel\Transport;

use Ngesend\Ngesend;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

final class NgesendTransport extends AbstractTransport
{
    public const IDEMPOTENCY_HEADER = 'X-Ngesend-Idempotency-Key';
    public const SCHEDULED_AT_HEADER = 'X-Ngesend-Scheduled-At';
    public const TEMPLATE_ID_HEADER = 'X-Ngesend-Template-Id';
    public const VARIABLES_HEADER = 'X-Ngesend-Variables';
    public const EMAIL_ID_RESPONSE_HEADER = 'X-Ngesend-Email-Id';

    public function __construct(
        private readonly Ngesend $ngesend,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        try {
            $email = MessageConverter::toEmail($message->getOriginalMessage());
        } catch (Throwable $exc) {
            throw new TransportException(
                sprintf('Unable to convert message for ngesend transport: %s', $exc->getMessage()),
                0,
                $exc
            );
        }

        $envelope = $message->getEnvelope();
        $fromAddresses = $email->getFrom();
        $sender = $fromAddresses !== []
            ? $fromAddresses[0]
            : $envelope->getSender();

        $toList = $this->stringifyAddresses($this->resolveToRecipients($email, $envelope->getRecipients()));
        $ccList = $this->stringifyAddresses($email->getCc());
        $bccList = $this->stringifyAddresses($this->resolveBccRecipients($email, $envelope->getRecipients()));
        $replyToList = $this->stringifyAddresses($email->getReplyTo());

        $payload = [
            'from' => $sender->toString(),
            'to' => $toList,
        ];

        if ($ccList !== []) {
            $payload['cc'] = $ccList;
        }
        if ($bccList !== []) {
            $payload['bcc'] = $bccList;
        }
        if ($replyToList !== []) {
            $payload['reply_to'] = $replyToList;
        }

        $subject = $email->getSubject();
        if (is_string($subject) && $subject !== '') {
            $payload['subject'] = $subject;
        }

        $htmlBody = $email->getHtmlBody();
        if (is_string($htmlBody) && $htmlBody !== '') {
            $payload['html'] = $htmlBody;
        }

        $textBody = $email->getTextBody();
        if (is_string($textBody) && $textBody !== '') {
            $payload['text'] = $textBody;
        }

        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $disposition = $part->getDisposition();
            if ($disposition === 'inline') {
                continue;
            }

            $filename = $part->getFilename();
            if (!is_string($filename) || trim($filename) === '') {
                $filename = $part->getName();
            }
            if (!is_string($filename) || trim($filename) === '') {
                $filename = 'attachment.bin';
            }

            $contentType = trim($part->getMediaType() . '/' . $part->getMediaSubtype(), '/');
            $entry = [
                'filename' => $filename,
                'raw_content' => $part->getBody(),
            ];
            if ($contentType !== '') {
                $entry['content_type'] = $contentType;
            }
            $attachments[] = $entry;
        }

        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        $headers = $email->getHeaders();
        $requestOptions = [];

        if ($headers->has(self::IDEMPOTENCY_HEADER)) {
            $idemVal = trim($headers->get(self::IDEMPOTENCY_HEADER)->getBodyAsString());
            if ($idemVal !== '') {
                $requestOptions['idempotencyKey'] = $idemVal;
            }
            $headers->remove(self::IDEMPOTENCY_HEADER);
        } elseif ($headers->has('Idempotency-Key')) {
            $idemVal = trim($headers->get('Idempotency-Key')->getBodyAsString());
            if ($idemVal !== '') {
                $requestOptions['idempotencyKey'] = $idemVal;
            }
            $headers->remove('Idempotency-Key');
        }

        if ($headers->has(self::SCHEDULED_AT_HEADER)) {
            $schedVal = trim($headers->get(self::SCHEDULED_AT_HEADER)->getBodyAsString());
            if ($schedVal !== '') {
                $payload['scheduled_at'] = $schedVal;
            }
            $headers->remove(self::SCHEDULED_AT_HEADER);
        }

        if ($headers->has(self::TEMPLATE_ID_HEADER)) {
            $tplVal = trim($headers->get(self::TEMPLATE_ID_HEADER)->getBodyAsString());
            if ($tplVal !== '') {
                $payload['template_id'] = $tplVal;
            }
            $headers->remove(self::TEMPLATE_ID_HEADER);
        }

        if ($headers->has(self::VARIABLES_HEADER)) {
            $varsRaw = trim($headers->get(self::VARIABLES_HEADER)->getBodyAsString());
            $headers->remove(self::VARIABLES_HEADER);
            if ($varsRaw !== '') {
                $decodedVars = json_decode($varsRaw, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedVars)) {
                    throw new TransportException(
                        sprintf('Invalid JSON in %s header: %s', self::VARIABLES_HEADER, json_last_error_msg())
                    );
                }
                $payload['variables'] = $decodedVars;
            }
        }

        try {
            $response = $this->ngesend->emails->send($payload, $requestOptions);
        } catch (Throwable $exc) {
            throw new TransportException(
                sprintf('Request to ngesend API failed: %s', $exc->getMessage()),
                0,
                $exc
            );
        }

        $emailId = isset($response['id']) && is_string($response['id']) ? $response['id'] : '';
        if ($emailId !== '') {
            $email->getHeaders()->addTextHeader(self::EMAIL_ID_RESPONSE_HEADER, $emailId);
            $message->setMessageId($emailId);
        }
    }

    /**
     * @param array<int, Address> $envelopeRecipients
     * @return array<int, Address>
     */
    private function resolveToRecipients(Email $email, array $envelopeRecipients): array
    {
        $to = $email->getTo();
        if ($to !== []) {
            return $to;
        }
        return $envelopeRecipients;
    }

    /**
     * Includes explicit `Bcc` headers as well as envelope-only recipients (e.g. `Mail::bcc()` when Symfony strips the Bcc header).
     *
     * @param array<int, Address> $envelopeRecipients
     * @return array<int, Address>
     */
    private function resolveBccRecipients(Email $email, array $envelopeRecipients): array
    {
        $explicitBcc = $email->getBcc();
        if ($explicitBcc !== []) {
            return $explicitBcc;
        }

        $visibleEmails = [];
        foreach (array_merge($email->getTo(), $email->getCc()) as $addr) {
            $visibleEmails[strtolower($addr->getAddress())] = true;
        }

        if ($visibleEmails === []) {
            return [];
        }

        $envelopeOnlyBcc = [];
        foreach ($envelopeRecipients as $recipient) {
            $lower = strtolower($recipient->getAddress());
            if (!isset($visibleEmails[$lower])) {
                $envelopeOnlyBcc[] = $recipient;
            }
        }

        return $envelopeOnlyBcc;
    }

    /**
     * @param array<int, Address> $addresses
     * @return list<string>
     */
    private function stringifyAddresses(array $addresses): array
    {
        $out = [];
        foreach ($addresses as $address) {
            $out[] = $address->toString();
        }
        return $out;
    }

    public function __toString(): string
    {
        return 'ngesend';
    }
}
