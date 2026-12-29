<?php
/**
 * Small academic helpers shared by the parent dashboard, progress and results
 * pages so every page grades and colours scores the same way.
 */

/** Score as a whole percentage of the total marks (total defaults to 100). */
function parent_score_pct($score, $total): int
{
    $total = (float) $total > 0 ? (float) $total : 100.0;
    return (int) round(((float) $score / $total) * 100);
}

/** Marks without trailing zeros: 80.00 -> "80", 72.50 -> "72.5". */
function parent_marks($value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
}

/**
 * Institute letter grade from a percentage:
 * A >= 90, B+ >= 80, B >= 70, C+ >= 65, C >= 55, S >= 40, F < 40.
 */
function parent_grade_letter(float $pct): string
{
    foreach ([90 => 'A', 80 => 'B+', 70 => 'B', 65 => 'C+', 55 => 'C', 40 => 'S'] as $min => $grade) {
        if ($pct >= $min) {
            return $grade;
        }
    }
    return 'F';
}

/** Progress-bar tone: green from 75 %, amber from 50 %, red below. */
function parent_pct_tone(?int $pct): string
{
    if ($pct === null) {
        return '';
    }
    return $pct >= 75 ? 'tone-success' : ($pct >= 50 ? 'tone-warning' : 'tone-danger');
}
