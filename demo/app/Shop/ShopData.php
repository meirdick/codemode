<?php

declare(strict_types=1);

namespace App\Shop;

use RuntimeException;

/**
 * The shop data of the corpus tool set "shop" (database/data/shop.json, the
 * same file as packages/laravel-mcp/workbench/data/shop.json), ported from
 * the JavaScript fakes of the tool set.
 * Reads the file once; writes change only this copy, in memory, for one
 * request. Today is 2026-12-01.
 */
class ShopData
{
    public const TODAY = '2026-12-01';

    /**
     * @var array<string, mixed>|null
     */
    protected static ?array $loaded = null;

    /**
     * @var array<string, list<array<string, mixed>>>
     */
    public array $db;

    protected int $nowMinute = 0;

    public function __construct()
    {
        $this->db = static::$loaded ??= json_decode((string) file_get_contents(static::path()), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function path(): string
    {
        return database_path('data/shop.json');
    }

    /**
     * A timestamp for a write: today, one minute after the last write.
     */
    public function now(): string
    {
        $this->nowMinute++;

        return sprintf('%sT%02d:%02d:00Z', self::TODAY, 9 + intdiv($this->nowMinute, 60), $this->nowMinute % 60);
    }

    /**
     * @return array<string, mixed>
     */
    public function order(int $id): array
    {
        return $this->find('orders', 'id', $id) ?? throw new RuntimeException("Order {$id} not found.");
    }

    /**
     * @return array<string, mixed>
     */
    public function customer(int $id): array
    {
        return $this->find('customers', 'id', $id) ?? throw new RuntimeException("Customer {$id} not found.");
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $table, string $key, mixed $value): ?array
    {
        foreach ($this->db[$table] as $row) {
            if ($row[$key] === $value) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function where(string $table, string $key, mixed $value): array
    {
        return array_values(array_filter($this->db[$table], fn (array $row): bool => $row[$key] === $value));
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array{refunded_cents: int, refundable_cents: int}
     */
    public function refundTotals(array $order): array
    {
        $approved = $pending = 0;

        foreach ($this->where('refunds', 'order_id', $order['id']) as $refund) {
            $approved += $refund['status'] === 'approved' ? $refund['amount_cents'] : 0;
            $pending += $refund['status'] === 'pending' ? $refund['amount_cents'] : 0;
        }

        $refundable = in_array($order['status'], ['cancelled', 'pending'], true) ? 0 : max(0, $order['total_cents'] - $approved - $pending);

        return ['refunded_cents' => $approved, 'refundable_cents' => $refundable];
    }

    /**
     * Sales lines in a day range, with the order discount split across lines by value.
     *
     * @return list<array{order: array<string, mixed>, item: array<string, mixed>, discount: int}>
     */
    public function salesLines(?string $from, ?string $to, bool $includeCancelled): array
    {
        $lines = [];

        foreach ($this->db['orders'] as $order) {
            if (! static::inRange($order['placed_at'], $from, $to) || (! $includeCancelled && $order['status'] === 'cancelled')) {
                continue;
            }

            $items = $this->where('order_items', 'order_id', $order['id']);
            $left = $order['discount_cents'];

            foreach ($items as $n => $item) {
                $share = $n === count($items) - 1 ? $left : (int) round($order['discount_cents'] * $item['line_total_cents'] / $order['subtotal_cents']);
                $left -= $share;
                $lines[] = ['order' => $order, 'item' => $item, 'discount' => $share];
            }
        }

        return $lines;
    }

    public static function inRange(string $iso, ?string $from, ?string $to): bool
    {
        $day = substr($iso, 0, 10);

        return ($from === null || $day >= $from) && ($to === null || $day <= $to);
    }

    public static function checkDates(?string $from, ?string $to, string $fromName, string $toName): void
    {
        if ($from !== null && $to !== null && $from > $to) {
            throw new RuntimeException("{$fromName} ({$from}) is after {$toName} ({$to}).");
        }
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Sort newest first by a key, then by id descending.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function newestFirst(array $rows, string $key): array
    {
        usort($rows, fn (array $a, array $b): int => strcmp($b[$key], $a[$key]) ?: $b['id'] <=> $a['id']);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public static function cursorPage(array $rows, array $input, int $defaultLimit): array
    {
        $size = $input['limit'] ?? $defaultLimit;
        $offset = isset($input['cursor']) ? static::decodeCursor($input['cursor']) : 0;

        return [
            'data' => array_slice($rows, $offset, $size),
            'next_cursor' => $offset + $size < count($rows) ? rtrim(strtr(base64_encode('offset:'.($offset + $size)), '+/', '-_'), '=') : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $input
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public static function pagePage(array $rows, array $input, int $defaultPerPage): array
    {
        $page = $input['page'] ?? 1;
        $size = $input['per_page'] ?? $defaultPerPage;

        return [
            'data' => array_slice($rows, ($page - 1) * $size, $size),
            'meta' => ['current_page' => $page, 'per_page' => $size, 'total' => count($rows), 'last_page' => max(1, (int) ceil(count($rows) / $size))],
        ];
    }

    protected static function decodeCursor(string $cursor): int
    {
        $text = base64_decode(strtr($cursor, '-_', '+/'), true);

        if ($text === false || preg_match('/^offset:(\d+)$/', $text, $matches) !== 1) {
            throw new RuntimeException('Invalid cursor. Pass the next_cursor value of the previous page unchanged, or omit cursor for the first page.');
        }

        return (int) $matches[1];
    }
}
