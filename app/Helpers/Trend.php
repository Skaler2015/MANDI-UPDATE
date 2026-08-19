<?php
declare(strict_types=1);

namespace MandiUpdate\Helpers;

/**
 * Day-on-day price comparison (brief §14).
 *
 * Reports only what the two data points say. There is no forecast, no advice
 * and no claim about market direction beyond the arithmetic — and when there is
 * no earlier day to compare against, it says so instead of implying stability.
 */
final class Trend
{
    public const UP     = 'up';
    public const DOWN   = 'down';
    public const FLAT   = 'flat';
    public const UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $direction,
        public readonly ?float $current = null,
        public readonly ?float $previous = null,
        public readonly ?string $previousDate = null,
    ) {
    }

    public static function between(?float $current, ?float $previous, ?string $previousDate = null): self
    {
        if ($current === null || $previous === null || $previous <= 0.0) {
            return new self(self::UNKNOWN, $current, $previous, $previousDate);
        }

        $delta = $current - $previous;
        $direction = match (true) {
            abs($delta) < 0.005 => self::FLAT,
            $delta > 0          => self::UP,
            default             => self::DOWN,
        };

        return new self($direction, $current, $previous, $previousDate);
    }

    public function known(): bool
    {
        return $this->direction !== self::UNKNOWN;
    }

    public function change(): ?float
    {
        return $this->known() ? round((float) $this->current - (float) $this->previous, 2) : null;
    }

    public function percent(): ?float
    {
        if (!$this->known() || $this->previous === null || $this->previous == 0.0) {
            return null;
        }

        return round((($this->current - $this->previous) / $this->previous) * 100, 2);
    }

    /** तेजी / मंदी / स्थिर */
    public function label(): string
    {
        return match ($this->direction) {
            self::UP   => 'तेजी',
            self::DOWN => 'मंदी',
            self::FLAT => 'स्थिर',
            default    => 'तुलना उपलब्ध नहीं',
        };
    }

    public function cssClass(): string
    {
        return match ($this->direction) {
            self::UP   => 'trend-up',
            self::DOWN => 'trend-down',
            self::FLAT => 'trend-flat',
            default    => 'trend-unknown',
        };
    }

    /** "+₹130 (+2.27%)" */
    public function formatted(): string
    {
        $change = $this->change();
        $percent = $this->percent();

        if ($change === null) {
            return '—';
        }

        $sign = $change > 0 ? '+' : ($change < 0 ? '−' : '');

        return sprintf(
            '%s%s%s',
            $sign,
            Format::rupees(abs($change)),
            $percent === null ? '' : sprintf(' (%s%s%%)', $sign, Format::indianNumber(abs($percent), 2))
        );
    }
}
