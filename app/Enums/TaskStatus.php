<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Assigned => 'Assigned',
            self::InProgress => 'In Progress',
            self::Resolved => 'Resolved',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-gold-100 text-gold-700 border border-gold-200 dark:bg-gold-700/20 dark:text-gold-200 dark:border-gold-700/40',
            self::Assigned => 'bg-sage-100 text-forest-700 border border-sage-200 dark:bg-forest-800/60 dark:text-sage-100 dark:border-forest-700',
            self::InProgress => 'bg-terracotta-100 text-terracotta-700 border border-terracotta-200 dark:bg-terracotta-700/25 dark:text-terracotta-200 dark:border-terracotta-600/40',
            self::Resolved => 'bg-forest-100 text-forest-800 border border-forest-200 dark:bg-forest-700/40 dark:text-forest-100 dark:border-forest-600',
            self::Completed => 'bg-forest-600 text-canvas-paper border border-forest-700 dark:bg-forest-500 dark:text-canvas-paper dark:border-forest-400',
            self::Cancelled => 'bg-canvas-warm text-charcoal-500 border border-canvas-border dark:bg-charcoal-800 dark:text-charcoal-400 dark:border-charcoal-700',
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Cancelled => true,
            default => false,
        };
    }

    public function allowsContentEdit(): bool
    {
        return match ($this) {
            self::Open, self::Assigned, self::InProgress => true,
            default => false,
        };
    }

    public function allowsCommentOrAttachment(): bool
    {
        return ! $this->isTerminal();
    }
}
