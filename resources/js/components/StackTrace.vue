<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { computed, ref } from 'vue';

const props = defineProps<{
    trace: string | null;
}>();

// Split once; a 20 KB trace is ~200 lines, cheap enough to keep as a computed.
const lines = computed<string[]>(() => {
    if (!props.trace) return [];
    return props.trace.replace(/\r\n/g, '\n').replace(/\n+$/, '').split('\n');
});

const open = ref(false);
const copied = ref(false);

const copyTrace = async () => {
    if (!props.trace) return;
    try {
        await navigator.clipboard.writeText(props.trace);
        copied.value = true;
        window.setTimeout(() => (copied.value = false), 1500);
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
        <p v-if="!trace" class="text-sm text-[#706f6c] dark:text-[#A1A09A]">No stack trace recorded.</p>

        <Collapsible v-else v-model:open="open">
            <div class="flex items-center justify-between gap-2">
                <CollapsibleTrigger
                    class="flex items-center gap-2 rounded-md px-1 py-0.5 text-sm font-medium text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"
                >
                    <span aria-hidden="true" class="text-[#706f6c] dark:text-[#A1A09A]">{{ open ? '▾' : '▸' }}</span>
                    <span>Stack trace</span>
                    <span class="text-xs font-normal text-[#706f6c] dark:text-[#A1A09A]">
                        {{ lines.length }} line{{ lines.length === 1 ? '' : 's' }}
                    </span>
                </CollapsibleTrigger>

                <button
                    v-if="open"
                    type="button"
                    class="rounded-md border border-[#19140035] px-3 py-1 text-xs hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                    @click="copyTrace"
                >
                    {{ copied ? 'Copied!' : 'Copy trace' }}
                </button>
            </div>

            <CollapsibleContent>
                <div
                    class="mt-3 max-h-96 w-full overflow-auto overscroll-contain rounded-lg border border-[#19140035] bg-[#FAFAF9] dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                >
                    <ol class="min-w-max p-3 font-mono text-xs leading-relaxed">
                        <li v-for="(line, i) in lines" :key="i" class="flex whitespace-pre">
                            <span
                                aria-hidden="true"
                                class="sticky left-0 w-8 shrink-0 select-none bg-[#FAFAF9] pr-2 text-right text-[#706f6c] dark:bg-[#0a0a0a] dark:text-[#A1A09A]"
                            >
                                {{ i + 1 }}
                            </span>
                            <span class="text-[#1b1b18] dark:text-[#EDEDEC]">{{ line }}</span>
                        </li>
                    </ol>
                </div>
            </CollapsibleContent>
        </Collapsible>
    </div>
</template>
