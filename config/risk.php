<?php
// Risk Score = Likelihood (1–5) × Impact (1–5).
// Banding is centralized here so the register and matrix classify scores identically.
return [
    'formula' => 'Likelihood × Impact',
    'bands' => [
        ['min' => 1, 'max' => 4, 'label' => 'Rendah', 'class' => 'risk-low'],
        ['min' => 5, 'max' => 9, 'label' => 'Sedang', 'class' => 'risk-moderate'],
        ['min' => 10, 'max' => 16, 'label' => 'Tinggi', 'class' => 'risk-high'],
        ['min' => 17, 'max' => 25, 'label' => 'Ekstrem', 'class' => 'risk-extreme']
    ],
    'likelihood' => [
        1 => 'Sangat jarang', 2 => 'Jarang', 3 => 'Mungkin terjadi', 4 => 'Sering', 5 => 'Hampir pasti'
    ],
    'impact' => [
        1 => 'Tidak signifikan', 2 => 'Ringan', 3 => 'Sedang', 4 => 'Besar', 5 => 'Kritis'
    ],
    'mitigation_statuses' => ['Belum dimulai', 'Dalam proses', 'Selesai']
];

function risk_band_for_score(int $score, array $config): array
{
    foreach ($config['bands'] as $band) {
        if ($score >= $band['min'] && $score <= $band['max']) return $band;
    }
    throw new InvalidArgumentException('Skor risiko harus berada pada rentang 1–25.');
}
