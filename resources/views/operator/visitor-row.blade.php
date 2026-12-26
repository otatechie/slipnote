<div class="py-2">
    <div class="flex items-baseline justify-between gap-3">
        <span class="truncate text-[14px] text-ink">{{ $row['label'] }}</span>
        <span class="shrink-0 text-[13px] tabular-nums text-muted"><span class="font-semibold text-ink">{{ number_format($row['total']) }}</span> · {{ $share($row['total']) }}</span>
    </div>
    <div class="mt-1.5 h-1 min-w-1 rounded-r bg-neon/50" style="width: {{ round($row['total'] / max(1, $visitors['total']) * 100, 1) }}%" aria-hidden="true"></div>
</div>
