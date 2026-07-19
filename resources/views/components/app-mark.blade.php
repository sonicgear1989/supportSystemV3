@props(['compact' => false])

<span {{ $attributes->class(['inline-flex min-w-0 items-center gap-2.5']) }}>
    <span class="relative grid size-9 shrink-0 place-items-center overflow-hidden rounded-[0.8rem] border border-white/80 bg-[linear-gradient(145deg,rgba(70,158,255,.95),rgba(0,102,224,.92)_56%,rgba(94,92,230,.82))] text-[0.66rem] font-bold tracking-[0.04em] text-white shadow-[inset_0_1px_1px_rgb(255_255_255/0.65),inset_0_-1px_rgb(0_56_150/0.25),0_5px_12px_rgb(0_78_173/0.28)]" aria-hidden="true">
        <span class="absolute -left-2 -top-3 size-8 rounded-full bg-white/30 blur-[7px]"></span>
        <span class="absolute inset-x-1 bottom-0 h-1/2 rounded-full bg-[#7ac3ff]/20 blur-[5px]"></span>
        <span class="relative">SO</span>
    </span>
    @unless($compact)
        <span class="min-w-0 leading-tight">
            <span class="block truncate text-[0.86rem] font-semibold tracking-[-0.02em] text-ink">Support Operations</span>
            <span class="mt-0.5 block truncate text-[0.64rem] font-medium text-muted">Service Workspace</span>
        </span>
    @endunless
</span>
