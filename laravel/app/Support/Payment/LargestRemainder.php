<?php

namespace App\Support\Payment;

/**
 * Phân bổ một số nguyên theo tỷ trọng. Tổng kết quả bằng đúng số cần chia.
 */
final class LargestRemainder
{
    /**
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function allocate(array $weights, int $total): array
    {
        $count = count($weights);
        if ($count === 0) {
            return [];
        }
        if ($total < 0) {
            throw new \InvalidArgumentException('Số cần phân bổ không được âm.');
        }

        $sum = 0;
        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new \InvalidArgumentException('Tỷ trọng không được âm.');
            }
            $sum += $weight;
        }

        if ($total === 0 || $sum === 0) {
            return array_fill(0, $count, 0);
        }

        $floors = [];
        $fractions = [];
        $assigned = 0;
        foreach ($weights as $index => $weight) {
            $raw = intdiv($total * $weight, $sum);
            $floors[$index] = $raw;
            $fractions[$index] = ($total * $weight) % $sum;
            $assigned += $raw;
        }

        $remain = $total - $assigned;
        $order = range(0, $count - 1);
        usort($order, static function (int $a, int $b) use ($fractions): int {
            if ($fractions[$a] === $fractions[$b]) {
                return $a <=> $b;
            }

            return $fractions[$b] <=> $fractions[$a];
        });

        for ($i = 0; $i < $remain; $i++) {
            $floors[$order[$i]]++;
        }

        return array_values($floors);
    }
}
