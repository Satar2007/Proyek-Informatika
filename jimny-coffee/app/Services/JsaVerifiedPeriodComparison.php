<?php

declare(strict_types=1);

namespace App\Services;

/** Only explicitly requested comparisons of two server-selected POS periods. */
final class JsaVerifiedPeriodComparison
{
    public function matches(string $message): bool
    {
        return (bool) preg_match('/^bandingkan\s+(?:omzet|penjualan)\s+periode\s+ini\s+dengan\s+periode\s+sebelumnya[.!?]?$/iu', trim($message));
    }

    public function respond(array $snapshot): array
    {
        $current = $snapshot['current'] ?? [];
        $previous = $snapshot['previous'] ?? [];
        foreach ([$current, $previous] as $period) {
            if (!is_array($period) || !is_int($period['sales_rp'] ?? null) || $period['sales_rp'] < 0
                || !is_string($period['from'] ?? null) || !is_string($period['through'] ?? null)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $period['from'])
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $period['through'])) {
                return [
                    'answer' => 'Data perbandingan omzet belum dapat diverifikasi. Periksa laporan POS.',
                    'source' => 'unavailable', 'mode' => 'pos', 'engine' => 'laravel_fallback',
                    'fallback' => true, 'answer_verified' => false, 'calculation_verified' => false,
                ];
            }
        }
        $calculator = new JsaBusinessCalculator();
        return [
            'answer' => 'Penjualan sebelum pajak, transaksi sukses dan lunas. Periode sebelumnya '
                .$previous['from'].' s.d. '.$previous['through'].'; periode ini '
                .$current['from'].' s.d. '.$current['through'].'. '
                .$calculator->explain($previous['sales_rp'], $current['sales_rp'], 'rupiah')
                .' Sumber: riwayat POS, termasuk data sintetis yang diimpor untuk tugas.',
            'source' => 'pos_database', 'mode' => 'pos', 'engine' => 'calculator:pos_period_change',
            'fallback' => false, 'answer_verified' => true, 'calculation_verified' => true,
        ];
    }
}
