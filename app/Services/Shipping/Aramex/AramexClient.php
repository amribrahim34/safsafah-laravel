<?php

namespace App\Services\Shipping\Aramex;

use App\Exceptions\ShippingException;
use App\Exceptions\ShippingOutcomeUnknownException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** The HTTP side of Aramex's JSON services: signing, sending and reading errors. */
class AramexClient
{
    private const REQUIRED = ['username', 'password', 'account_number', 'account_pin', 'account_entity', 'account_country_code'];

    public function isConfigured(): bool
    {
        foreach (self::REQUIRED as $key) {
            if (blank(config("shipping.aramex.{$key}"))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  string  $service  e.g. "Shipping/Service_1_0.svc/json/CreateShipments"
     *
     * @throws ShippingException
     */
    public function call(string $service, array $payload): array
    {
        if (! $this->isConfigured()) {
            throw new ShippingException(__('shipping.not_configured', ['provider' => 'Aramex']));
        }

        $url = rtrim((string) config('shipping.aramex.base_url'), '/').'/'.$service;

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->connectTimeout(10)
                ->timeout(30)
                ->post($url, ['ClientInfo' => $this->clientInfo()] + $payload);
        } catch (ConnectionException $e) {
            Log::error(__METHOD__.' | Aramex unreachable', ['service' => $service, 'error' => $e->getMessage()]);

            // cURL 6 and 7 mean no connection was ever made, so the request cannot have arrived.
            $neverSent = preg_match('/cURL error (6|7):/', $e->getMessage()) === 1;
            $exception = $neverSent ? ShippingException::class : ShippingOutcomeUnknownException::class;

            throw new $exception(__('shipping.unreachable', ['provider' => 'Aramex']));
        }

        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ! array_key_exists('HasErrors', $body)) {
            Log::error(__METHOD__.' | unexpected Aramex response', ['service' => $service, 'status' => $response->status()]);

            throw new ShippingOutcomeUnknownException(__('shipping.unreadable', ['provider' => 'Aramex']));
        }

        if ($body['HasErrors']) {
            $message = $this->errorMessage($body);
            Log::warning(__METHOD__.' | Aramex refused the request', ['service' => $service, 'errors' => $message]);

            throw new ShippingException($message);
        }

        return $body;
    }

    /** WCF's date format, which the services expect for every date. */
    public function date(\DateTimeInterface $date): string
    {
        return '/Date('.$date->getTimestamp().'000)/';
    }

    private function clientInfo(): array
    {
        return [
            'UserName' => config('shipping.aramex.username'),
            'Password' => config('shipping.aramex.password'),
            'Version' => 'v1.0',
            'AccountNumber' => config('shipping.aramex.account_number'),
            'AccountPin' => config('shipping.aramex.account_pin'),
            'AccountEntity' => config('shipping.aramex.account_entity'),
            'AccountCountryCode' => config('shipping.aramex.account_country_code'),
            'Source' => 24,
        ];
    }

    /** Errors sit at the top level, or on the individual shipment that was rejected. */
    private function errorMessage(array $body): string
    {
        $notifications = $body['Notifications'] ?? [];

        foreach ($body['Shipments'] ?? [] as $shipment) {
            $notifications = array_merge($notifications, $shipment['Notifications'] ?? []);
        }

        $messages = collect($notifications)
            ->map(fn (array $n) => trim(($n['Code'] ?? '').' '.($n['Message'] ?? '')))
            ->filter()
            ->unique()
            ->implode(' | ');

        return $messages !== '' ? "Aramex: {$messages}" : __('shipping.unreadable', ['provider' => 'Aramex']);
    }
}
