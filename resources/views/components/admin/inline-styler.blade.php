@props([
    'target',
    'compact' => false,
])

<div x-data="inlineStyler({{ Js::from($target) }})" class="inline-flex flex-col gap-1.5 w-full">
    {{-- Inline Toolbar --}}
    <div class="flex flex-wrap items-center justify-between gap-1.5 py-1">
        <div class="flex flex-wrap items-center gap-1 text-[11px]">
            <span class="text-[10px] font-bold uppercase tracking-wider text-stone-400 mr-1 select-none">Style:</span>
            
            <button type="button" @click="wrap('accent')" 
                    class="px-2 py-0.5 rounded-md bg-amber-50 hover:bg-amber-100 text-maroon border border-amber-200 font-semibold cursor-pointer transition-colors shadow-2xs" 
                    title="Wrap in Brand Accent ([accent]...[/accent])">
                ✦ Accent
            </button>

            <button type="button" @click="wrap('crimson')" 
                    class="px-2 py-0.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold cursor-pointer transition-colors shadow-2xs" 
                    title="Wrap in Crimson Red ([crimson]...[/crimson])">
                ● Crimson
            </button>

            <button type="button" @click="wrap('mint')" 
                    class="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold cursor-pointer transition-colors shadow-2xs" 
                    title="Wrap in Mint Green ([mint]...[/mint])">
                ● Mint
            </button>

            <button type="button" @click="wrap('cream')" 
                    class="px-2 py-0.5 rounded-md bg-amber-100/60 hover:bg-amber-100 text-amber-900 border border-amber-300 font-bold cursor-pointer transition-colors shadow-2xs" 
                    title="Wrap in Cream ([cream]...[/cream])">
                ● Cream
            </button>

            <button type="button" @click="wrap('gold')" 
                    class="px-2 py-0.5 rounded-md bg-yellow-50 hover:bg-yellow-100 text-yellow-800 border border-yellow-200 font-bold cursor-pointer transition-colors shadow-2xs" 
                    title="Wrap in Gold ([gold]...[/gold])">
                ● Gold
            </button>

            <button type="button" @click="wrap('bold')" 
                    class="px-2 py-0.5 rounded-md bg-stone-100 hover:bg-stone-200 text-stone-900 border border-stone-300 font-extrabold cursor-pointer transition-colors shadow-2xs" 
                    title="Bold ([bold]...[/bold])">
                B
            </button>

            <button type="button" @click="wrap('italic')" 
                    class="px-2 py-0.5 rounded-md bg-stone-100 hover:bg-stone-200 text-stone-800 border border-stone-300 italic cursor-pointer transition-colors shadow-2xs" 
                    title="Italic ([italic]...[/italic])">
                I
            </button>

            <button type="button" @click="wrap('underline')" 
                    class="px-2 py-0.5 rounded-md bg-stone-100 hover:bg-stone-200 text-stone-800 border border-stone-300 underline cursor-pointer transition-colors shadow-2xs" 
                    title="Underline ([underline]...[/underline])">
                U
            </button>

            <button type="button" @click="wrap('badge')" 
                    class="px-2 py-0.5 rounded-md bg-maroon/10 hover:bg-maroon/20 text-maroon border border-maroon/20 font-bold cursor-pointer transition-colors shadow-2xs" 
                    title="Pill Badge ([badge]...[/badge])">
                [Badge]
            </button>
        </div>

        {{-- Preview Toggle --}}
        <button type="button" @click="previewOpen = !previewOpen" 
                class="inline-flex items-center gap-1 text-[11px] font-semibold text-stone-500 hover:text-stone-800 cursor-pointer">
            <span x-text="previewOpen ? 'Hide Preview' : '👁️ Preview'"></span>
        </button>
    </div>

    {{-- Live Preview Box --}}
    <div x-show="previewOpen" x-cloak 
         class="p-3 rounded-xl bg-stone-50 border border-stone-200 text-xs text-stone-700 leading-relaxed shadow-inner transition-all">
        <span class="text-[10px] font-bold uppercase tracking-wider text-stone-400 block mb-1">Live Styled Output Preview:</span>
        <div x-show="previewHtml" x-html="previewHtml"></div>
        <div x-show="!previewHtml" class="text-stone-400 italic">Type text with tags above to see preview</div>
    </div>
</div>
