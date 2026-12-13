<?php

namespace App\Services\Shipping\Aramex;

use App\Enums\ShipmentStatusEnum;
use App\Exceptions\ShippingException;
use App\Exceptions\ShippingOutcomeUnknownException;
use App\Services\Shipping\Contracts\ShippingProvider;
use App\Services\Shipping\Data\BookedShipment;
use App\Services\Shipping\Data\RateQuote;
use App\Services\Shipping\Data\ShipmentData;
use App\Services\Shipping\Data\TrackingResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** Translates the shop's shipping calls into Aramex's Shipping, Rate, Tracking and Location services. */
class AramexAdapter implements ShippingProvider
{
    /** Aramex update codes with a meaning the shop cares about. Any other scan counts as in transit. */
    private const STATUS_BY_CODE = [
        'SH014' => ShipmentStatusEnum::CREATED,
        'SH003' => ShipmentStatusEnum::OUT_FOR_DELIVERY,
        'SH005' => ShipmentStatusEnum::DELIVERED,
        'SH006' => ShipmentStatusEnum::DELIVERED,
        'SH069' => ShipmentStatusEnum::RETURNED,
    ];

    public function __construct(private readonly AramexClient $client) {}

    public function key(): string
    {
        return 'aramex';
    }

    public function name(): string
    {
        return 'Aramex';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function cities(string $search = ''): array
    {
        $country = config('shipping.country_code');

        return Cache::remember(
            'shipping:aramex:cities:'.$country.':'.md5(mb_strtolower($search)),
            now()->addDay(),
            function () use ($country, $search) {
                $body = $this->client->call('Location/Service_1_0.svc/json/FetchCities', [
                    'CountryCode' => $country,
                    'State' => null,
                    'NameStartsWith' => $search,
                ]);

                return array_values($body['Cities'] ?? []);
            },
        );
    }

    public function rate(ShipmentData $data): RateQuote
    {
        $body = $this->client->call('RateCalculator/Service_1_0.svc/json/CalculateRate', [
            'OriginAddress' => $this->shipperAddress(),
            'DestinationAddress' => $this->recipientAddress($data),
            'ShipmentDetails' => $this->details($data),
            'PreferredCurrencyCode' => config('shipping.currency'),
        ]);

        $amount = $body['TotalAmount']['Value'] ?? null;

        if (! is_numeric($amount) || $amount <= 0) {
            throw new ShippingException(__('shipping.no_rate', ['provider' => $this->name()]));
        }

        return new RateQuote((float) $amount, $body['TotalAmount']['CurrencyCode'] ?: config('shipping.currency'));
    }

    public function createShipment(ShipmentData $data): BookedShipment
    {
        $shipper = config('shipping.shipper');
        $now = now();

        $body = $this->client->call('Shipping/Service_1_0.svc/json/CreateShipments', [
            'Shipments' => [[
                'Reference1' => $data->reference,
                'Shipper' => [
                    'Reference1' => $data->reference,
                    'AccountNumber' => config('shipping.aramex.account_number'),
                    'PartyAddress' => $this->shipperAddress(),
                    'Contact' => $this->contact($shipper['name'], $shipper['company'], $shipper['phone'], $shipper['email']),
                ],
                'Consignee' => [
                    'Reference1' => $data->reference,
                    'PartyAddress' => $this->recipientAddress($data),
                    // Aramex insists on a company name; for a person it is their own name.
                    // The shop's email stands in for customers who have none.
                    'Contact' => $this->contact($data->recipientName, $data->recipientName, $data->recipientPhone, $data->recipientEmail ?: $shipper['email']),
                ],
                'ShippingDateTime' => $this->client->date($now),
                'DueDate' => $this->client->date($now->copy()->addDays(3)),
                'Comments' => (string) $data->notes,
                'Details' => $this->details($data),
            ]],
            // 9201 is Aramex's standard waybill label, returned as a link.
            'LabelInfo' => ['ReportID' => 9201, 'ReportType' => 'URL'],
        ]);

        $shipment = $body['Shipments'][0] ?? null;

        if (empty($shipment['ID'])) {
            throw new ShippingOutcomeUnknownException(__('shipping.unreadable', ['provider' => $this->name()]));
        }

        return new BookedShipment((string) $shipment['ID'], $shipment['ShipmentLabel']['LabelURL'] ?? null);
    }

    public function track(string $trackingNumber): TrackingResult
    {
        $body = $this->client->call('Tracking/Service_1_0.svc/json/TrackShipments', [
            'Shipments' => [$trackingNumber],
            'GetLastTrackingUpdateOnly' => false,
        ]);

        // A list of {Key: waybill, Value: [updates]}. A new waybill is absent until its first scan.
        $updates = collect($body['TrackingResults'] ?? [])
            ->firstWhere('Key', $trackingNumber)['Value'] ?? [];

        $events = collect($updates)
            ->map(fn (array $update) => [
                'code' => (string) ($update['UpdateCode'] ?? ''),
                'description' => (string) ($update['UpdateDescription'] ?? ''),
                'location' => (string) ($update['UpdateLocation'] ?? ''),
                'at' => $this->parseDate($update['UpdateDateTime'] ?? null),
            ])
            ->sortByDesc('at')
            ->values()
            ->all();

        if ($events === []) {
            return new TrackingResult(null);
        }

        return new TrackingResult(
            self::STATUS_BY_CODE[$events[0]['code']] ?? ShipmentStatusEnum::IN_TRANSIT,
            $events,
        );
    }

    public function trackingUrl(string $trackingNumber): ?string
    {
        return sprintf(config('shipping.aramex.tracking_url'), rawurlencode($trackingNumber));
    }

    private function parseDate(?string $value): ?string
    {
        if (! $value || ! preg_match('/\/Date\((\d+)/', $value, $match)) {
            return null;
        }

        return CarbonImmutable::createFromTimestampMs((int) $match[1])->utc()->toIso8601String();
    }

    private function shipperAddress(): array
    {
        $shipper = config('shipping.shipper');

        if (blank($shipper['city']) || blank($shipper['address']) || blank($shipper['phone']) || blank($shipper['name'])) {
            throw new ShippingException(__('shipping.shipper_missing'));
        }

        return $this->address($shipper['address'], $shipper['city']);
    }

    private function recipientAddress(ShipmentData $data): array
    {
        return $this->address($data->address, $data->city);
    }

    private function address(string $text, string $city): array
    {
        // Aramex address lines are short, so a long free-text address is spread over three.
        $lines = mb_str_split(trim(preg_replace('/\s+/u', ' ', $text)), 50);

        return [
            'Line1' => $lines[0] ?? '',
            'Line2' => $lines[1] ?? '',
            'Line3' => implode('', array_slice($lines, 2)),
            'City' => $city,
            'CountryCode' => config('shipping.country_code'),
        ];
    }

    private function contact(string $name, string $company, string $phone, ?string $email): array
    {
        return [
            'PersonName' => $name,
            'CompanyName' => $company,
            'PhoneNumber1' => $phone,
            'PhoneNumber2' => '',
            'CellPhone' => $phone,
            'EmailAddress' => (string) $email,
            'Type' => '',
        ];
    }

    private function details(ShipmentData $data): array
    {
        $cod = $data->codAmount > 0;

        // Aramex rejects the whole request if a required field is absent, even one it may leave null.
        return [
            'Dimensions' => null,
            'ActualWeight' => ['Unit' => 'KG', 'Value' => $data->weight],
            'ChargeableWeight' => null,
            'ProductGroup' => config('shipping.aramex.product_group'),
            'ProductType' => config('shipping.aramex.product_type'),
            'PaymentType' => config('shipping.aramex.payment_type'),
            'PaymentOptions' => '',
            'NumberOfPieces' => $data->pieces,
            'DescriptionOfGoods' => config('shipping.defaults.description'),
            'GoodsOriginCountry' => config('shipping.country_code'),
            // "CODS" tells Aramex to collect the cash at the door.
            'Services' => $cod ? 'CODS' : '',
            'CashOnDeliveryAmount' => $cod
                ? ['CurrencyCode' => config('shipping.currency'), 'Value' => $data->codAmount]
                : null,
        ];
    }
}
