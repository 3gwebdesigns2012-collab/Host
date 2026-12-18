<?php

namespace App\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Import a researched, source-linked CSV in bounded batches without inventing stock or prices. */
final class ImportShopCatalogCommand extends Command
{
    protected $signature = 'shop:catalog-import
        {file : CSV with researched product listings}
        {--batch=200 : Valid rows per database insert (1–1000)}
        {--dry-run : Validate rows and check duplicates without inserting}';

    protected $description = 'Bulk-import researched Jumia Kenya product listings with the initial KES 1,000 markup.';

    private const REQUIRED_COLUMNS = [
        'sku', 'name', 'category', 'description', 'reference_price_kes', 'price_source_url', 'price_checked_at', 'images',
    ];

    private const OPTIONAL_COLUMNS = ['brand', 'summary', 'slug'];

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        $batchSize = filter_var($this->option('batch'), FILTER_VALIDATE_INT);
        if (! is_int($batchSize) || $batchSize < 1 || $batchSize > 1000) {
            $this->error('--batch must be a whole number between 1 and 1000.');
            return self::FAILURE;
        }
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('The CSV file does not exist or cannot be read.');
            return self::FAILURE;
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->error('The CSV file could not be opened.');
            return self::FAILURE;
        }

        $header = fgetcsv($stream, 0, ',', '"', '');
        if (! is_array($header) || $header === []) {
            fclose($stream);
            $this->error('The CSV file must start with a header row.');
            return self::FAILURE;
        }
        $columns = array_map(static function ($column): string {
            $value = (string) $column;
            return strtolower(trim(preg_replace('/^\\xEF\\xBB\\xBF/', '', $value) ?? $value));
        }, $header);
        if (count($columns) !== count(array_unique($columns))) {
            fclose($stream);
            $this->error('The CSV header contains duplicate column names.');
            return self::FAILURE;
        }
        $missing = array_values(array_diff(self::REQUIRED_COLUMNS, $columns));
        if ($missing !== []) {
            fclose($stream);
            $this->error('Missing required CSV columns: '.implode(', ', $missing).'.');
            return self::FAILURE;
        }

        $lineNumber = 1;
        $valid = 0;
        $imported = 0;
        $duplicates = 0;
        $rejected = 0;
        $errorsShown = 0;
        $batch = [];
        $seenSkus = [];
        $seenSlugs = [];
        $dryRun = (bool) $this->option('dry-run');

        try {
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $lineNumber++;
                if ($values === [null] || $values === []) {
                    continue;
                }
                $raw = [];
                foreach ($columns as $index => $column) {
                    $raw[$column] = trim((string) ($values[$index] ?? ''));
                }
                try {
                    $row = $this->prepareRow($raw);
                } catch (\InvalidArgumentException $exception) {
                    $rejected++;
                    if ($errorsShown < 20) {
                        $this->warn('Line '.$lineNumber.': '.$exception->getMessage());
                        $errorsShown++;
                    }
                    continue;
                }

                $skuKey = strtolower($row['sku']);
                $slugKey = strtolower($row['slug']);
                if (isset($seenSkus[$skuKey]) || isset($seenSlugs[$slugKey])) {
                    $duplicates++;
                    continue;
                }
                $seenSkus[$skuKey] = true;
                $seenSlugs[$slugKey] = true;
                $batch[] = $row;
                $valid++;

                if (count($batch) >= $batchSize) {
                    $result = $this->flushBatch($batch, $dryRun);
                    $imported += $result['inserted'];
                    $duplicates += $result['duplicates'];
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $result = $this->flushBatch($batch, $dryRun);
                $imported += $result['inserted'];
                $duplicates += $result['duplicates'];
            }
        } catch (Throwable $exception) {
            $this->error('Import stopped after CSV line '.$lineNumber.': '.$exception->getMessage());
            return self::FAILURE;
        } finally {
            fclose($stream);
        }

        $this->info(sprintf(
            '%s: %s valid row(s), %s imported, %s duplicate(s) skipped, %s rejected.',
            $dryRun ? 'Dry run complete' : 'Import complete',
            number_format($valid),
            number_format($imported),
            number_format($duplicates),
            number_format($rejected),
        ));
        if ($dryRun) {
            $this->line('No product rows were written. Remove --dry-run only after reviewing the source pages and images.');
        }

        return $rejected > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<string,string> $raw @return array<string,mixed> */
    private function prepareRow(array $raw): array
    {
        $sku = strtoupper(trim((string) ($raw['sku'] ?? '')));
        $name = trim((string) ($raw['name'] ?? ''));
        $category = trim((string) ($raw['category'] ?? ''));
        $description = trim((string) ($raw['description'] ?? ''));
        $referenceKes = filter_var((string) ($raw['reference_price_kes'] ?? ''), FILTER_VALIDATE_INT);
        $sourceUrl = trim((string) ($raw['price_source_url'] ?? ''));
        $checkedAt = trim((string) ($raw['price_checked_at'] ?? ''));
        $brand = trim((string) ($raw['brand'] ?? ''));
        $summary = trim((string) ($raw['summary'] ?? ''));
        $slugInput = trim((string) ($raw['slug'] ?? ''));

        if ($sku === '' || strlen($sku) > 80 || preg_match('/^[A-Z0-9._-]+$/', $sku) !== 1) {
            throw new \InvalidArgumentException('SKU is required and may contain letters, digits, dots, underscores and hyphens only (max 80).');
        }
        if (mb_strlen($name) < 3 || mb_strlen($name) > 190) {
            throw new \InvalidArgumentException('Product name must be between 3 and 190 characters.');
        }
        if ($category === '' || mb_strlen($category) > 80) {
            throw new \InvalidArgumentException('Category is required and may not exceed 80 characters.');
        }
        if (mb_strlen($description) < 8 || mb_strlen($description) > 12000) {
            throw new \InvalidArgumentException('Description must be between 8 and 12,000 characters.');
        }
        if (! is_int($referenceKes) || $referenceKes < 1 || $referenceKes > 9_999_000) {
            throw new \InvalidArgumentException('Reference price must be a whole KES amount from 1 to 9,999,000.');
        }
        if ($brand !== '' && mb_strlen($brand) > 100) {
            throw new \InvalidArgumentException('Brand may not exceed 100 characters.');
        }
        if ($summary !== '' && mb_strlen($summary) > 500) {
            throw new \InvalidArgumentException('Summary may not exceed 500 characters.');
        }

        $host = strtolower((string) parse_url($sourceUrl, PHP_URL_HOST));
        if (filter_var($sourceUrl, FILTER_VALIDATE_URL) === false || ! str_starts_with($sourceUrl, 'https://')
            || ($host !== 'jumia.co.ke' && ! str_ends_with($host, '.jumia.co.ke'))) {
            throw new \InvalidArgumentException('Reference URL must be an HTTPS Jumia Kenya product listing.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $checkedAt);
        if ($date === false || $date->format('Y-m-d') !== $checkedAt) {
            throw new \InvalidArgumentException('Price checked date must use YYYY-MM-DD and match the actual observation date.');
        }

        $images = array_values(array_filter(array_map('trim', explode('|', (string) ($raw['images'] ?? ''))), static fn (string $image): bool => $image !== ''));
        if (count($images) < 3 || count($images) > 10 || count($images) !== count(array_unique($images))) {
            throw new \InvalidArgumentException('Provide 3–10 distinct product image URLs or local image paths, separated with |.');
        }
        foreach ($images as $image) {
            if (str_starts_with($image, '/')) {
                if (preg_match('#^/(?:assets/shop/|storage/)[A-Za-z0-9._/-]+$#', $image) !== 1) {
                    throw new \InvalidArgumentException('Local product images must use /assets/shop/ or /storage/ paths.');
                }
                continue;
            }
            if (filter_var($image, FILTER_VALIDATE_URL) === false || ! str_starts_with($image, 'https://')
                || (string) parse_url($image, PHP_URL_HOST) === '') {
                throw new \InvalidArgumentException('Product image URLs must use HTTPS.');
            }
        }

        $slug = Str::slug($slugInput !== '' ? $slugInput : $name);
        if ($slug === '' || strlen($slug) > 180 || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) {
            throw new \InvalidArgumentException('Product slug must contain lowercase letters, digits and hyphens (max 180).');
        }

        $now = now();
        $referenceMinor = $referenceKes * 100;
        return [
            'sku' => $sku,
            'slug' => $slug,
            'name' => $name,
            'brand' => $brand !== '' ? $brand : null,
            'category' => $category,
            'summary' => $summary !== '' ? $summary : null,
            'description' => $description,
            'reference_price_minor' => $referenceMinor,
            'price_minor' => $referenceMinor + 100000,
            'markup_minor' => 100000,
            'price_source_url' => $sourceUrl,
            'price_checked_at' => $date->format('Y-m-d').' 00:00:00',
            'images' => json_encode($images, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            // A catalogue listing is not a stock ledger. Start at zero and require a physical count.
            'stock_on_hand' => 0,
            'stock_verified' => false,
            'is_published' => true,
            'is_on_sale' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @param array<int,array<string,mixed>> $rows @return array{inserted:int,duplicates:int} */
    private function flushBatch(array $rows, bool $dryRun): array
    {
        $skus = array_column($rows, 'sku');
        $slugs = array_column($rows, 'slug');
        $existingSkus = DB::table('shop_products')->whereIn('sku', $skus)->pluck('sku')
            ->mapWithKeys(static fn ($sku): array => [strtolower((string) $sku) => true])->all();
        $existingSlugs = DB::table('shop_products')->whereIn('slug', $slugs)->pluck('slug')
            ->mapWithKeys(static fn ($slug): array => [strtolower((string) $slug) => true])->all();
        $newRows = array_values(array_filter($rows, static fn (array $row): bool => ! isset($existingSkus[strtolower($row['sku'])]) && ! isset($existingSlugs[strtolower($row['slug'])])));
        $duplicates = count($rows) - count($newRows);
        if ($dryRun || $newRows === []) {
            return ['inserted' => 0, 'duplicates' => $duplicates];
        }

        return ['inserted' => (int) DB::table('shop_products')->insertOrIgnore($newRows), 'duplicates' => $duplicates];
    }
}
