<?php

namespace App\Support\Admin;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Bộ lọc ngày báo cáo theo lịch Asia/Ho_Chi_Minh, rồi đổi sang UTC để khớp created_at.
 */
final class ReportPeriod
{
    public const TZ = 'Asia/Ho_Chi_Minh';

    public const MAX_DAYS = 366;

    /**
     * @return array{
     *   type: string,
     *   date_from: string,
     *   date_to: string,
     *   utc_start: ?string,
     *   utc_end: ?string,
     *   local_from: string,
     *   local_to: string,
     *   lines: list<array{label: string, value: string}>,
     *   year: int,
     *   grain: string,
     *   unbounded: bool
     * }
     */
    public static function resolve(string $type, string $dateFrom, string $dateTo): array
    {
        $type = trim($type);
        $dateFrom = trim($dateFrom);
        $dateTo = trim($dateTo);

        if ($type !== '' && ! in_array($type, ['day', 'week', 'month', 'year'], true)) {
            throw new InvalidArgumentException('Bộ lọc kỳ không hợp lệ.');
        }
        if ($dateFrom !== '') {
            self::assertDate($dateFrom);
        }
        if ($dateTo !== '') {
            self::assertDate($dateTo);
        }

        $tz = new DateTimeZone(self::TZ);
        $now = new DateTimeImmutable('now', $tz);
        $localStart = null;
        $localEnd = null;
        $lines = [['label' => 'Múi giờ', 'value' => self::TZ]];

        if ($type !== '') {
            switch ($type) {
                case 'day':
                    $localStart = $now->setTime(0, 0, 0);
                    $localEnd = $now->setTime(23, 59, 59);
                    $lines[] = ['label' => 'Kỳ', 'value' => 'Hôm nay'];
                    break;
                case 'week':
                    $localStart = $now->modify('monday this week')->setTime(0, 0, 0);
                    $localEnd = $now->modify('sunday this week')->setTime(23, 59, 59);
                    $lines[] = ['label' => 'Kỳ', 'value' => 'Tuần này'];
                    break;
                case 'month':
                    $localStart = $now->modify('first day of this month')->setTime(0, 0, 0);
                    $localEnd = $now->modify('last day of this month')->setTime(23, 59, 59);
                    $lines[] = ['label' => 'Kỳ', 'value' => 'Tháng này'];
                    break;
                case 'year':
                    $localStart = $now->setDate((int) $now->format('Y'), 1, 1)->setTime(0, 0, 0);
                    $localEnd = $now->setDate((int) $now->format('Y'), 12, 31)->setTime(23, 59, 59);
                    $lines[] = ['label' => 'Kỳ', 'value' => 'Năm nay'];
                    break;
            }
        } else {
            if ($dateFrom !== '') {
                $localStart = new DateTimeImmutable($dateFrom . ' 00:00:00', $tz);
                $lines[] = ['label' => 'Từ ngày', 'value' => $dateFrom];
            }
            if ($dateTo !== '') {
                $localEnd = new DateTimeImmutable($dateTo . ' 23:59:59', $tz);
                $lines[] = ['label' => 'Đến ngày', 'value' => $dateTo];
            }
        }

        if ($localStart && $localEnd && $localStart > $localEnd) {
            throw new InvalidArgumentException('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.');
        }
        if ($localStart && $localEnd) {
            $days = (int) $localStart->diff($localEnd)->days + 1;
            if ($days > self::MAX_DAYS) {
                throw new InvalidArgumentException('Khoảng ngày tối đa ' . self::MAX_DAYS . ' ngày.');
            }
        }

        $utc = new DateTimeZone('UTC');
        $unbounded = $localStart === null && $localEnd === null;
        $year = (int) ($localEnd ?? $localStart ?? $now)->format('Y');
        $grain = 'month';
        if (! $unbounded && $type !== 'year') {
            $spanStart = $localStart ?? $localEnd;
            $spanEnd = $localEnd ?? $localStart;
            $days = (int) $spanStart->diff($spanEnd)->days + 1;
            $grain = $days <= 62 ? 'day' : 'month';
        }

        return [
            'type' => $type,
            'date_from' => $type === '' ? $dateFrom : '',
            'date_to' => $type === '' ? $dateTo : '',
            'utc_start' => $localStart?->setTimezone($utc)->format('Y-m-d H:i:s'),
            'utc_end' => $localEnd?->setTimezone($utc)->format('Y-m-d H:i:s'),
            'local_from' => $localStart?->format('Y-m-d') ?? '',
            'local_to' => $localEnd?->format('Y-m-d') ?? '',
            'lines' => $lines,
            'year' => $year,
            'grain' => $grain,
            'unbounded' => $unbounded,
        ];
    }

    public static function assertDate(string $value): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new InvalidArgumentException('Ngày lọc không hợp lệ.');
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        if (! checkdate($month, $day, $year)) {
            throw new InvalidArgumentException('Ngày lọc không hợp lệ.');
        }
    }

    public static function saigonDateFromUtc(string $utc): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(self::TZ))
            ->format('Y-m-d');
    }

    public static function formatUtc(string $utc, string $format = 'd/m/Y H:i'): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(self::TZ))
            ->format($format);
    }
}
