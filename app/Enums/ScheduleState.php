<?php

namespace App\Enums;

enum ScheduleState: string
{
    case Enabled = 'enabled';
    case Paused = 'paused';
    case Finished = 'finished';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Enabled => 'Enabled',
            self::Paused => 'Paused',
            self::Finished => 'Finished',
            self::Disabled => 'Disabled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Enabled => 'bg-sage-100 text-forest-700 border border-sage-200 dark:bg-forest-800/60 dark:text-sage-100 dark:border-forest-700',
            self::Paused => 'bg-gold-100 text-gold-700 border border-gold-200 dark:bg-gold-700/20 dark:text-gold-200 dark:border-gold-700/40',
            self::Finished => 'bg-canvas-warm text-charcoal-600 border border-canvas-border dark:bg-charcoal-800 dark:text-charcoal-300 dark:border-charcoal-700',
            self::Disabled => 'bg-terracotta-100 text-terracotta-700 border border-terracotta-200 dark:bg-terracotta-700/25 dark:text-terracotta-200 dark:border-terracotta-600/40',
        };
    }
}
