<?php
declare(strict_types=1);
namespace GeoCaptcha;

use GeoIp2\Database\Reader;

final class GeoIp
{
    public function __construct(private readonly string $databasePath) {}

    public function countryCode(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) return null;
        if (!is_file($this->databasePath)) throw new \RuntimeException('GeoLite2 database is missing');
        try {
            $reader = new Reader($this->databasePath);
            try { return strtoupper($reader->country($ip)->country->isoCode ?? ''); }
            finally { $reader->close(); }
        } catch (\GeoIp2\Exception\AddressNotFoundException) {
            return null;
        }
    }
}
