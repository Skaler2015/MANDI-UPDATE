<?php
declare(strict_types=1);

namespace MandiUpdate\Services\Chart;

use MandiUpdate\Helpers\Format;

/**
 * Price trend chart as inline SVG (brief §14).
 *
 * Server-rendered on purpose: no charting library, no JavaScript, nothing
 * fetched from a CDN. The chart is part of the HTML, so it appears with the
 * first paint, works with JS disabled, scales with the viewport through its
 * viewBox, and costs nothing in page weight beyond the markup itself.
 *
 * Each point carries a native SVG <title>, which browsers show as a tooltip —
 * again with no script. The chart is also given a text description for screen
 * readers, and the same numbers appear in the table beneath it, so no
 * information exists only in the graphic.
 */
final class SvgLineChart
{
    private const WIDTH = 760;
    private const HEIGHT = 260;
    private const PAD_LEFT = 62;
    private const PAD_RIGHT = 14;
    private const PAD_TOP = 16;
    private const PAD_BOTTOM = 30;

    /**
     * @param list<array{price_date:string,modal_price:float|string}> $series
     *        newest-first (as the repository returns it)
     */
    public function render(array $series, string $label = 'मॉडल भाव'): string
    {
        // Plot oldest -> newest, left to right.
        $points = array_values(array_reverse(array_map(
            static fn (array $row): array => [
                'date'  => (string) $row['price_date'],
                'value' => (float) $row['modal_price'],
            ],
            $series
        )));

        $count = count($points);
        if ($count === 0) {
            return '';
        }

        $values = array_column($points, 'value');
        $min = min($values);
        $max = max($values);

        // A flat series would divide by zero; give it a band to sit in.
        if ($max - $min < 0.01) {
            $pad = max(1.0, $max * 0.05);
            $min -= $pad;
            $max += $pad;
        } else {
            $headroom = ($max - $min) * 0.12;
            $min -= $headroom;
            $max += $headroom;
        }

        $plotWidth = self::WIDTH - self::PAD_LEFT - self::PAD_RIGHT;
        $plotHeight = self::HEIGHT - self::PAD_TOP - self::PAD_BOTTOM;

        $x = static function (int $index) use ($count, $plotWidth): float {
            if ($count === 1) {
                return self::PAD_LEFT + $plotWidth / 2;
            }
            return self::PAD_LEFT + ($index / ($count - 1)) * $plotWidth;
        };

        $y = static function (float $value) use ($min, $max, $plotHeight): float {
            return self::PAD_TOP + (($max - $value) / ($max - $min)) * $plotHeight;
        };

        $svg = [];
        // No preserveAspectRatio="none": stretching the viewBox would distort the
        // axis labels, badly so on a narrow screen.
        $svg[] = sprintf(
            '<svg class="price-chart" viewBox="0 0 %d %d" role="img" '
            . 'aria-label="%s" xmlns="http://www.w3.org/2000/svg">',
            self::WIDTH,
            self::HEIGHT,
            $this->escape($this->summary($points, $label))
        );
        $svg[] = '<title>' . $this->escape($label) . '</title>';

        // Horizontal grid with rupee labels.
        for ($i = 0; $i <= 4; $i++) {
            $value = $max - (($max - $min) / 4) * $i;
            $gridY = round($y($value), 1);

            $svg[] = sprintf(
                '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" class="chart-grid" />',
                self::PAD_LEFT,
                $gridY,
                self::WIDTH - self::PAD_RIGHT,
                $gridY
            );
            $svg[] = sprintf(
                '<text x="%.1f" y="%.1f" class="chart-axis-label" text-anchor="end">%s</text>',
                self::PAD_LEFT - 8,
                $gridY + 4,
                $this->escape(Format::rupees($value))
            );
        }

        // Filled area, then the line on top.
        if ($count > 1) {
            $area = [sprintf('%.1f,%.1f', $x(0), self::PAD_TOP + $plotHeight)];
            $line = [];

            foreach ($points as $index => $point) {
                $px = $x($index);
                $py = $y($point['value']);
                $area[] = sprintf('%.1f,%.1f', $px, $py);
                $line[] = sprintf('%.1f,%.1f', $px, $py);
            }

            $area[] = sprintf('%.1f,%.1f', $x($count - 1), self::PAD_TOP + $plotHeight);

            $svg[] = '<polygon class="chart-area" points="' . implode(' ', $area) . '" />';
            $svg[] = '<polyline class="chart-line" points="' . implode(' ', $line) . '" />';
        }

        // Points, each with a native tooltip.
        foreach ($points as $index => $point) {
            $svg[] = sprintf(
                '<circle cx="%.1f" cy="%.1f" r="%s" class="chart-point"><title>%s</title></circle>',
                $x($index),
                $y($point['value']),
                $count > 60 ? '2.5' : '4',
                $this->escape(Format::hindiDate($point['date']) . ' — ' . Format::rupees($point['value']))
            );
        }

        // Date labels: first, last, and a few in between, without crowding.
        $labelIndexes = $this->labelIndexes($count);
        foreach ($labelIndexes as $index) {
            $anchor = $index === 0 ? 'start' : ($index === $count - 1 ? 'end' : 'middle');

            $svg[] = sprintf(
                '<text x="%.1f" y="%.1f" class="chart-axis-label" text-anchor="%s">%s</text>',
                $x($index),
                self::HEIGHT - 10,
                $anchor,
                $this->escape(date('d/m', (int) strtotime($points[$index]['date'])))
            );
        }

        $svg[] = '</svg>';

        return implode("\n", $svg);
    }

    /** @return list<int> */
    private function labelIndexes(int $count): array
    {
        if ($count <= 1) {
            return [0];
        }
        if ($count <= 6) {
            return range(0, $count - 1);
        }

        $wanted = 5;
        $step = ($count - 1) / ($wanted - 1);
        $indexes = [];

        for ($i = 0; $i < $wanted; $i++) {
            $indexes[] = (int) round($i * $step);
        }

        return array_values(array_unique($indexes));
    }

    /** @param list<array{date:string,value:float}> $points */
    private function summary(array $points, string $label): string
    {
        $first = $points[0];
        $last = $points[count($points) - 1];

        return sprintf(
            '%s: %s (%s) से %s (%s) तक, %d दिन के आंकड़े',
            $label,
            Format::rupees($first['value']),
            Format::hindiDate($first['date']),
            Format::rupees($last['value']),
            Format::hindiDate($last['date']),
            count($points)
        );
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
