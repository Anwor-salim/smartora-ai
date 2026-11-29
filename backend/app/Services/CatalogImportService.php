<?php

namespace App\Services;

use App\Models\Company;
use App\Support\CatalogSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CatalogImportService
{
    public function __construct(
        protected DocumentParserService $parser
    ) {}

    /**
     * Parse an uploaded PDF / Excel / Word / CSV / TXT file and extract catalog items
     * mapped to the company's configured CatalogSettings fields.
     *
     * @return array{items: array<int, array<string, mixed>>, mode: string, raw_text_preview: string, warnings: string[]}
     */
    public function extractFromFile(Company $company, string $filePath, string $extension): array
    {
        $cfg = CatalogSettings::forCompany($company);
        $enabledFields = array_values(array_filter($cfg['fields'], fn (array $f) => !empty($f['enabled'])));
        $defaultCurrency = $cfg['default_currency'];

        $parsed = $this->parser->parseFile($filePath, $extension);
        $text = trim((string) ($parsed['text'] ?? ''));
        $rows = is_array($parsed['data'] ?? null) ? $parsed['data'] : [];
        $warnings = [];

        // Ignore synthetic PDF section rows when deciding if true tabular data exists
        $isRealTable = !empty($rows) && !$this->isSyntheticPdfRows($rows);

        $items = [];
        $mode = 'text_deterministic';

        if ($isRealTable) {
            $items = $this->extractFromTableRows($rows, $enabledFields, $defaultCurrency);
            $mode = 'table_columns';
        }

        if (empty($items) && $text !== '') {
            $geminiItems = $this->extractViaGemini($company, $text, $enabledFields, $defaultCurrency);
            if (!empty($geminiItems)) {
                $items = $geminiItems;
                $mode = 'ai_extraction';
            } else {
                $items = $this->extractFromPlainText($text, $enabledFields, $defaultCurrency);
                $mode = 'text_deterministic';
            }
        }

        if (empty($items)) {
            $warnings[] = 'لم يتم العثور على أصناف واضحة تطابق الحقول المحددة. تأكد من وضوح الأسماء والأسعار في الملف.';
        }

        return [
            'items' => $items,
            'mode' => $mode,
            'raw_text_preview' => mb_substr($text, 0, 800),
            'warnings' => $warnings,
        ];
    }

    /**
     * Sanitize and normalize a single catalog item payload against configured fields.
     */
    public function normalizeItem(array $raw, array $enabledFields, string $defaultCurrency = 'ر.س'): ?array
    {
        $name = trim((string) ($raw['name'] ?? ''));
        if ($name === '') {
            return null;
        }

        $price = $this->parsePrice($raw['price'] ?? 0);
        $currency = trim((string) ($raw['currency'] ?? ''));
        if ($currency === '') {
            $currency = $defaultCurrency;
        }

        $extraIn = is_array($raw['extra_fields'] ?? null) ? $raw['extra_fields'] : [];
        $extraOut = [];
        foreach ($enabledFields as $f) {
            if (!empty($f['is_core'])) {
                continue;
            }
            $k = $f['key'];
            $val = $extraIn[$k] ?? ($raw[$k] ?? null);
            if ($val !== null && trim((string) $val) !== '') {
                $extraOut[$k] = mb_substr(trim((string) $val), 0, 500);
            }
        }

        return [
            'name' => mb_substr($name, 0, 180),
            'price' => $price,
            'currency' => mb_substr($currency, 0, 20),
            'category' => ($cat = trim((string) ($raw['category'] ?? ''))) !== '' ? mb_substr($cat, 0, 100) : null,
            'sku' => ($sku = trim((string) ($raw['sku'] ?? ''))) !== '' ? mb_substr($sku, 0, 60) : null,
            'description' => ($desc = trim((string) ($raw['description'] ?? ''))) !== '' ? mb_substr($desc, 0, 1000) : null,
            'extra_fields' => $extraOut,
            'is_available' => array_key_exists('is_available', $raw) ? (bool) $raw['is_available'] : true,
        ];
    }

    protected function isSyntheticPdfRows(array $rows): bool
    {
        $first = $rows[0] ?? null;
        if (!is_array($first)) {
            return false;
        }

        return array_key_exists('القسم / البند', $first) && array_key_exists('التفاصيل', $first);
    }

    protected function extractFromTableRows(array $rows, array $enabledFields, string $defaultCurrency): array
    {
        $firstRow = $rows[0] ?? [];
        if (!is_array($firstRow) || empty($firstRow)) {
            return [];
        }

        $headers = array_keys($firstRow);
        $colToField = [];

        foreach ($headers as $header) {
            $matchedKey = $this->matchHeaderToField((string) $header, $enabledFields);
            if ($matchedKey !== null) {
                $colToField[$header] = $matchedKey;
            }
        }

        // If no column matched `name`, fallback to first column when at least one other column matched
        if (!in_array('name', $colToField, true) && !empty($colToField)) {
            $colToField[$headers[0]] = 'name';
        }

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $mapped = ['extra_fields' => []];
            foreach ($row as $col => $val) {
                $valStr = trim((string) $val);
                if ($valStr === '') {
                    continue;
                }

                $fieldKey = $colToField[$col] ?? null;
                if ($fieldKey === null) {
                    if ($this->isAvailabilityHeader((string) $col)) {
                        $mapped['is_available'] = $this->parseAvailability($valStr);
                    }
                    continue;
                }

                if (in_array($fieldKey, CatalogSettings::CORE_KEYS, true)) {
                    $mapped[$fieldKey] = $valStr;
                } else {
                    $mapped['extra_fields'][$fieldKey] = $valStr;
                }
            }

            $normalized = $this->normalizeItem($mapped, $enabledFields, $defaultCurrency);
            if ($normalized !== null) {
                $items[] = $normalized;
            }
        }

        return $items;
    }

    protected function extractViaGemini(Company $company, string $text, array $enabledFields, string $defaultCurrency): array
    {
        $rawKey = $company->settings['gemini_api_key'] ?? null;
        $geminiKey = trim((string) ($rawKey ?: (getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? env('GEMINI_API_KEY', '')))));
        $isValid = $geminiKey !== '' && (
            ((str_starts_with($geminiKey, 'AIza') || str_starts_with($geminiKey, 'AQ.')) && strlen($geminiKey) >= 25)
            || app()->runningUnitTests()
        );

        if (!$isValid) {
            return [];
        }

        $fieldLines = [];
        foreach ($enabledFields as $f) {
            $req = !empty($f['required']) ? 'إلزامي' : 'اختياري';
            $aliases = !empty($f['aliases']) ? " (مرادفات: {$f['aliases']})" : '';
            $fieldLines[] = "- key: \"{$f['key']}\" | الاسم: \"{$f['label']}\" | النوع: {$f['type']} | {$req}{$aliases}";
        }

        $clipped = mb_substr($text, 0, 14000);
        $prompt = "استخرج جميع المنتجات أو الخدمات من النص التالي على شكل مصفوفة JSON.\n"
            . "استخدم فقط مفاتيح الحقول التالية (ضع الحقول غير الأساسية داخل كائن extra_fields):\n"
            . implode("\n", $fieldLines) . "\n\n"
            . "العملة الافتراضية عند عدم ذكر العملة: {$defaultCurrency}\n"
            . "أعد كائن JSON بصيغة: {\"items\": [{\"name\": \"...\", \"price\": 0, \"currency\": \"{$defaultCurrency}\", \"category\": null, \"sku\": null, \"description\": null, \"is_available\": true, \"extra_fields\": {}}]}\n"
            . "النص:\n" . $clipped;

        $models = [
            'models/gemini-flash-lite-latest',
            'models/gemini-3.5-flash-lite',
            'models/gemini-3.8-flash',
        ];

        foreach ($models as $model) {
            try {
                $res = Http::timeout(15)->connectTimeout(4)->post(
                    "https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$geminiKey}",
                    [
                        'contents' => [
                            ['role' => 'user', 'parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => [
                            'temperature' => 0.1,
                            'responseMimeType' => 'application/json',
                        ],
                    ]
                );

                if (!$res->successful()) {
                    continue;
                }

                $rawOut = trim((string) data_get($res->json(), 'candidates.0.content.parts.0.text', ''));
                if ($rawOut === '') {
                    continue;
                }

                $rawOut = preg_replace('/^```json\s*|\s*```$/i', '', $rawOut) ?? $rawOut;
                $decoded = json_decode($rawOut, true);
                $list = is_array($decoded['items'] ?? null) ? $decoded['items'] : (is_array($decoded) && array_is_list($decoded) ? $decoded : []);

                $out = [];
                foreach ($list as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $norm = $this->normalizeItem($entry, $enabledFields, $defaultCurrency);
                    if ($norm !== null) {
                        $out[] = $norm;
                    }
                }

                if (!empty($out)) {
                    return $out;
                }
            } catch (\Throwable $e) {
                Log::warning("Catalog Gemini extraction error ({$model}): " . $e->getMessage());
            }
        }

        return [];
    }

    protected function extractFromPlainText(string $text, array $enabledFields, string $defaultCurrency): array
    {
        $lines = preg_split("/\r\n|\r|\n/u", $text) ?: [];
        $items = [];
        $currentBlock = ['extra_fields' => []];
        $hasKeyValueBlocks = false;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                if (!empty($currentBlock['name'])) {
                    $norm = $this->normalizeItem($currentBlock, $enabledFields, $defaultCurrency);
                    if ($norm !== null) {
                        $items[] = $norm;
                    }
                }
                $currentBlock = ['extra_fields' => []];
                continue;
            }

            // Key: Value line matching a configured field
            if (preg_match('/^([^:：]{1,60})\s*[:：]\s*(.+)$/u', $line, $m)) {
                $matchedKey = $this->matchHeaderToField(trim($m[1]), $enabledFields);
                if ($matchedKey !== null) {
                    $hasKeyValueBlocks = true;
                    $val = trim($m[2]);
                    if ($matchedKey === 'name' && !empty($currentBlock['name'])) {
                        $norm = $this->normalizeItem($currentBlock, $enabledFields, $defaultCurrency);
                        if ($norm !== null) {
                            $items[] = $norm;
                        }
                        $currentBlock = ['extra_fields' => []];
                    }
                    if (in_array($matchedKey, CatalogSettings::CORE_KEYS, true)) {
                        $currentBlock[$matchedKey] = $val;
                    } else {
                        $currentBlock['extra_fields'][$matchedKey] = $val;
                    }
                    continue;
                }
            }

            // Delimited tabular line: "اسم الصنف | 120 | مشروبات | كبير"
            if (preg_match('/\s*\|\s*|\t/u', $line)) {
                $parts = array_values(array_filter(array_map('trim', preg_split('/\s*\|\s*|\t/u', $line) ?: []), fn ($p) => $p !== ''));
                if (count($parts) >= 2 && !$this->looksLikeHeaderRow($parts, $enabledFields)) {
                    $rowItem = $this->mapOrderedParts($parts, $enabledFields, $defaultCurrency);
                    if ($rowItem !== null) {
                        $items[] = $rowItem;
                        continue;
                    }
                }
            }

            // Inline price line: "قهوة مختصة - 25 ر.س" or "تنظيف أسنان 150 ريال"
            if (preg_match('/^(.+?)\s*[-–:]\s*([0-9٠-٩]+(?:[.,][0-9٠-٩]+)?)\s*(.*)$/u', $line, $pm)) {
                $namePart = trim($pm[1]);
                $pricePart = $pm[2];
                $rest = trim($pm[3]);
                if ($namePart !== '' && mb_strlen($namePart) >= 2) {
                    $items[] = $this->normalizeItem([
                        'name' => $namePart,
                        'price' => $pricePart,
                        'currency' => $this->extractCurrencyToken($rest) ?: $defaultCurrency,
                    ], $enabledFields, $defaultCurrency);
                }
            }
        }

        if ($hasKeyValueBlocks && !empty($currentBlock['name'])) {
            $norm = $this->normalizeItem($currentBlock, $enabledFields, $defaultCurrency);
            if ($norm !== null) {
                $items[] = $norm;
            }
        }

        return array_values(array_filter($items));
    }

    protected function mapOrderedParts(array $parts, array $enabledFields, string $defaultCurrency): ?array
    {
        $row = ['extra_fields' => []];
        $row['name'] = $parts[0] ?? '';

        $remainingFields = array_values(array_filter(
            $enabledFields,
            fn (array $f) => $f['key'] !== 'name'
        ));

        foreach (array_slice($parts, 1) as $idx => $val) {
            if (!isset($row['price']) && preg_match('/^[0-9٠-٩]+(?:[.,][0-9٠-٩]+)?(?:\s*[^\d\s]{1,10})?$/u', $val)) {
                $row['price'] = $val;
                $cur = $this->extractCurrencyToken($val);
                if ($cur !== null) {
                    $row['currency'] = $cur;
                }
                continue;
            }

            $targetField = $remainingFields[$idx] ?? null;
            if ($targetField === null) {
                continue;
            }
            $k = $targetField['key'];
            if (in_array($k, CatalogSettings::CORE_KEYS, true)) {
                $row[$k] = $val;
            } else {
                $row['extra_fields'][$k] = $val;
            }
        }

        return $this->normalizeItem($row, $enabledFields, $defaultCurrency);
    }

    protected function looksLikeHeaderRow(array $parts, array $enabledFields): bool
    {
        $matches = 0;
        foreach ($parts as $part) {
            if ($this->matchHeaderToField($part, $enabledFields) !== null) {
                $matches++;
            }
        }

        return $matches >= 2;
    }

    protected function matchHeaderToField(string $header, array $enabledFields): ?string
    {
        $normHeader = $this->normalizeHeader($header);
        if ($normHeader === '') {
            return null;
        }

        foreach ($enabledFields as $f) {
            $candidates = [$f['key'], $f['label']];
            if (!empty($f['aliases'])) {
                foreach (preg_split('/[,،\n]+/u', (string) $f['aliases']) ?: [] as $alias) {
                    $candidates[] = $alias;
                }
            }

            foreach ($candidates as $cand) {
                $normCand = $this->normalizeHeader((string) $cand);
                if ($normCand !== '' && ($normHeader === $normCand || str_contains($normHeader, $normCand))) {
                    return $f['key'];
                }
            }
        }

        return null;
    }

    protected function normalizeHeader(string $value): string
    {
        $v = mb_strtolower(trim($value));
        $v = str_replace(['أ', 'إ', 'آ'], 'ا', $v);
        $v = str_replace(['ة'], 'ه', $v);
        $v = str_replace(['ى'], 'ي', $v);
        $v = preg_replace('/[^\p{L}\p{N}_ ]/u', ' ', $v) ?? $v;

        return trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
    }

    protected function parsePrice(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return max(0.0, (float) $value);
        }

        $str = strtr((string) $value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٫' => '.', '،' => '', ',' => '',
        ]);

        if (preg_match('/([0-9]+(?:\.[0-9]+)?)/', $str, $m)) {
            return max(0.0, (float) $m[1]);
        }

        return 0.0;
    }

    protected function extractCurrencyToken(string $text): ?string
    {
        if (preg_match('/(ر\.س|ريال سعودي|ريال يمني|ريال|دولار|\$|SAR|USD|AED|درهم|دينار|جنيه)/ui', $text, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    protected function isAvailabilityHeader(string $header): bool
    {
        $norm = $this->normalizeHeader($header);

        return str_contains($norm, 'التوفر')
            || str_contains($norm, 'متوفر')
            || str_contains($norm, 'الحاله')
            || str_contains($norm, 'available')
            || str_contains($norm, 'status');
    }

    protected function parseAvailability(string $value): bool
    {
        $norm = $this->normalizeHeader($value);

        return !in_array($norm, ['0', 'false', 'no', 'لا', 'غير متوفر', 'نفذ', 'منتهي', 'unavailable'], true);
    }
}
