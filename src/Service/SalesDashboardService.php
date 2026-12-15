<?php

namespace App\Service;

use App\Dto\SalesIntervalQuery;
use App\Repository\OrderItemRepository;
use App\Repository\OrderRepository;

class SalesDashboardService
{
    public const DEFAULT_DAYS = 30;
    public const MAX_INTERVAL_DAYS = 366;

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly OrderItemRepository $orderItemRepository,
    ) {
    }

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     daysCount: int,
     *     totalRevenue: float,
     *     ordersCount: int,
     *     averageOrderValue: float,
     *     maxDailyRevenue: float,
     *     dailySales: list<array{date: string, label: string, revenue: float, ordersCount: int, heightPercent: float}>,
     *     topProducts: list<array{productId: int, productName: string, unitsSold: int, revenue: float, sharePercent: float}>,
     *     presets: list<array{label: string, from: string, to: string, active: bool}>
     * }
     */
    public function getAnalytics(SalesIntervalQuery $query, ?\DateTimeImmutable $referenceToday = null): array
    {
        $today = ($referenceToday ?? new \DateTimeImmutable('today'))->setTime(0, 0, 0);

        $toDate = ($query->to !== null && $query->to !== '')
            ? (new \DateTimeImmutable($query->to))->setTime(0, 0, 0)
            : $today;

        $fromDate = ($query->from !== null && $query->from !== '')
            ? (new \DateTimeImmutable($query->from))->setTime(0, 0, 0)
            : $toDate->modify(sprintf('-%d days', self::DEFAULT_DAYS - 1));

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        $diffDays = (int) $fromDate->diff($toDate)->days;
        if ($diffDays >= self::MAX_INTERVAL_DAYS) {
            $fromDate = $toDate->modify(sprintf('-%d days', self::MAX_INTERVAL_DAYS - 1));
        }

        $start = $fromDate->setTime(0, 0, 0);
        $end = $toDate->setTime(23, 59, 59);

        $dailyBuckets = [];
        $cursor = $fromDate;
        while ($cursor <= $toDate) {
            $key = $cursor->format('Y-m-d');
            $dailyBuckets[$key] = [
                'date' => $key,
                'label' => $cursor->format('d M'),
                'revenue' => 0.0,
                'ordersCount' => 0,
                'heightPercent' => 0.0,
            ];
            $cursor = $cursor->modify('+1 day');
        }

        $salesRows = $this->orderRepository->findCompletedSalesBetween($start, $end);

        $totalRevenue = 0.0;
        $ordersCount = 0;

        foreach ($salesRows as $row) {
            $dayKey = $row['createdAt']->format('Y-m-d');
            $amount = (float) $row['total'];
            $totalRevenue += $amount;
            ++$ordersCount;

            if (isset($dailyBuckets[$dayKey])) {
                $dailyBuckets[$dayKey]['revenue'] = round($dailyBuckets[$dayKey]['revenue'] + $amount, 2);
                ++$dailyBuckets[$dayKey]['ordersCount'];
            }
        }

        $totalRevenue = round($totalRevenue, 2);
        $averageOrderValue = $ordersCount > 0 ? round($totalRevenue / $ordersCount, 2) : 0.0;

        $maxDailyRevenue = 0.0;
        foreach ($dailyBuckets as $bucket) {
            if ($bucket['revenue'] > $maxDailyRevenue) {
                $maxDailyRevenue = $bucket['revenue'];
            }
        }

        $dailySales = [];
        foreach ($dailyBuckets as $bucket) {
            $bucket['heightPercent'] = $maxDailyRevenue > 0
                ? round(($bucket['revenue'] / $maxDailyRevenue) * 100, 1)
                : 0.0;
            $dailySales[] = $bucket;
        }

        $rawTopProducts = $this->orderItemRepository->findTopProductsBetween($start, $end, 5);
        $maxUnits = $rawTopProducts !== [] ? max(array_column($rawTopProducts, 'unitsSold')) : 0;

        $topProducts = array_values(array_map(
            static fn (array $item): array => [
                'productId' => $item['productId'],
                'productName' => $item['productName'],
                'unitsSold' => $item['unitsSold'],
                'revenue' => $item['revenue'],
                'sharePercent' => $maxUnits > 0 ? round(($item['unitsSold'] / $maxUnits) * 100, 1) : 0.0,
            ],
            $rawTopProducts
        ));

        $fromStr = $fromDate->format('Y-m-d');
        $toStr = $toDate->format('Y-m-d');
        $todayStr = $today->format('Y-m-d');

        $presets = [];
        foreach ([7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $days => $label) {
            $presetFrom = $today->modify(sprintf('-%d days', $days - 1))->format('Y-m-d');
            $presets[] = [
                'label' => $label,
                'from' => $presetFrom,
                'to' => $todayStr,
                'active' => $fromStr === $presetFrom && $toStr === $todayStr,
            ];
        }

        return [
            'from' => $fromStr,
            'to' => $toStr,
            'daysCount' => count($dailySales),
            'totalRevenue' => $totalRevenue,
            'ordersCount' => $ordersCount,
            'averageOrderValue' => $averageOrderValue,
            'maxDailyRevenue' => round($maxDailyRevenue, 2),
            'dailySales' => $dailySales,
            'topProducts' => $topProducts,
            'presets' => $presets,
        ];
    }
}
