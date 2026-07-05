<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use PharData;
use RecursiveIteratorIterator;
use Throwable;

class UpdateGeoIpDatabase extends Command
{
    protected $signature = 'geoip:update';

    protected $description = 'Download/update the MaxMind GeoLite2-City database';

    /**
     * Download the latest GeoLite2-City database and install it locally.
     *
     * Requires MAXMIND_LICENSE_KEY. Schedulable (e.g. monthly).
     */
    public function handle(): int
    {
        $key = config('shortener.geolocation.maxmind_license_key');

        if (empty($key)) {
            $this->error('MAXMIND_LICENSE_KEY is not set. Add it to your .env to download the database.');

            return self::FAILURE;
        }

        $destination = config('shortener.geolocation.database_path');
        $dir = dirname($destination);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $archive = $dir.'/GeoLite2-City.tar.gz';

        try {
            $this->info('Downloading GeoLite2-City database…');

            $response = Http::timeout(120)->sink($archive)->get('https://download.maxmind.com/app/geoip_download', [
                'edition_id' => 'GeoLite2-City',
                'license_key' => $key,
                'suffix' => 'tar.gz',
            ]);

            if (! $response->ok()) {
                $this->error("Download failed (HTTP {$response->status()}). Check your license key.");

                return self::FAILURE;
            }

            $this->extractDatabase($archive, $destination);
            @unlink($archive);

            $this->info("GeoLite2-City database updated at {$destination}");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('GeoIP update failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Extract the .mmdb file out of the downloaded tar.gz into place.
     */
    private function extractDatabase(string $archive, string $destination): void
    {
        $phar = new PharData($archive);

        foreach (new RecursiveIteratorIterator($phar) as $file) {
            if (str_ends_with($file->getFilename(), '.mmdb')) {
                // pathName looks like "phar://…/GeoLite2-City_XXXX/GeoLite2-City.mmdb"
                copy($file->getPathname(), $destination);

                return;
            }
        }

        throw new \RuntimeException('No .mmdb file found in the downloaded archive.');
    }
}
