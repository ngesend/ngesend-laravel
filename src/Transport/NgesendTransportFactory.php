<?php

declare(strict_types=1);

namespace Ngesend\Laravel\Transport;

use Ngesend\Ngesend;

final class NgesendTransportFactory
{
    public function __construct(
        private readonly Ngesend $ngesend,
    ) {
    }

    /**
     * Creates a `NgesendTransport`, allowing per-mailer API key or base_url overrides
     * inside `config/mail.php` (`mailers.ngesend.key` / `mailers.ngesend.api_key`).
     *
     * @param array<string, mixed> $config
     */
    public function make(array $config = []): NgesendTransport
    {
        $overrideKey = $config['api_key'] ?? $config['key'] ?? null;
        $overrideBaseUrl = $config['base_url'] ?? $config['url'] ?? null;

        if (
            (is_string($overrideKey) && trim($overrideKey) !== '')
            || (is_string($overrideBaseUrl) && trim($overrideBaseUrl) !== '')
        ) {
            $options = [];
            if (is_string($overrideBaseUrl) && trim($overrideBaseUrl) !== '') {
                $options['baseUrl'] = trim($overrideBaseUrl);
            }
            if (isset($config['timeout']) && (is_int($config['timeout']) || is_float($config['timeout']))) {
                $options['timeout'] = (float) $config['timeout'];
            }

            $keyToUse = is_string($overrideKey) && trim($overrideKey) !== ''
                ? trim($overrideKey)
                : null;

            if ($keyToUse !== null) {
                return new NgesendTransport(Ngesend::client($keyToUse, $options));
            }
        }

        return new NgesendTransport($this->ngesend);
    }
}
