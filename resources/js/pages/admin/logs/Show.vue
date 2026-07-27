<script setup lang="ts">
import StackTrace from '@/components/StackTrace.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface LogUser {
    id: number;
    name: string | null;
    email: string | null;
    deleted: boolean;
}

interface LogDetail {
    id: number;
    level: string;
    level_name: string;
    message: string;
    channel: string | null;
    context: Record<string, unknown> | null;
    context_raw: string | null;
    exception_class: string | null;
    file: string | null;
    line: number | null;
    trace: string | null;
    user: LogUser | null;
    url: string | null;
    method: string | null;
    ip: string | null;
    created_at: string;
}

const props = defineProps<{
    log: LogDetail;
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Admin', href: '/admin' },
    { title: 'Logs', href: '/admin/logs' },
    { title: `#${props.log.id}`, href: `/admin/logs/${props.log.id}` },
]);

const LEVEL_CLASSES: Record<string, string> = {
    emergency: 'bg-red-200 text-red-900 dark:bg-red-950 dark:text-red-200',
    alert: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    critical: 'bg-orange-200 text-orange-900 dark:bg-orange-950 dark:text-orange-200',
    error: 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-300',
    warning: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    notice: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300',
    info: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    debug: 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200',
};
const levelClass = computed(() => LEVEL_CLASSES[props.log.level.toLowerCase()] ?? 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200');

const pad = (n: number) => String(n).padStart(2, '0');

// Rendered as UTC on purpose — the stored value is UTC and admins compare it
// against server logs, not their own clock.
const utcFull = (iso: string) => {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())} UTC`;
};

const userLabel = computed(() => {
    const u = props.log.user;
    if (u === null) return 'System';
    if (u.deleted) return `Deleted user #${u.id}`;
    return u.name ?? `User #${u.id}`;
});

// ---- Context ----------------------------------------------------------------
const hasContext = computed(() => props.log.context !== null && Object.keys(props.log.context).length > 0);

// Top-level scalars are the skimmable part; everything else lives in the JSON pane.
const scalarEntries = computed<{ key: string; value: string }[]>(() => {
    const ctx = props.log.context;
    if (!ctx) return [];
    return Object.entries(ctx)
        .filter(([, v]) => v === null || ['string', 'number', 'boolean'].includes(typeof v))
        .map(([key, v]) => ({ key, value: v === null ? 'null' : String(v) }));
});

const contextJson = computed(() => (hasContext.value ? JSON.stringify(props.log.context, null, 2) : ''));

const copied = ref(false);
const copyContext = async () => {
    const text = contextJson.value || props.log.context_raw;
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        copied.value = true;
        window.setTimeout(() => (copied.value = false), 1500);
    } catch {
        copied.value = false;
    }
};
</script>

<template>
    <Head :title="`Log #${log.id}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <Link :href="route('admin.logs.index')" class="text-sm text-[#706f6c] hover:underline dark:text-[#A1A09A]">&larr; Back to logs</Link>

            <!-- Header -->
            <div class="flex flex-wrap items-center gap-3">
                <span class="rounded-full px-2 py-0.5 text-xs" :class="levelClass">{{ log.level_name }}</span>
                <h1 class="text-2xl font-semibold">Log #{{ log.id }}</h1>
                <span class="text-sm text-[#706f6c] dark:text-[#A1A09A]">{{ utcFull(log.created_at) }}</span>
            </div>

            <!-- Message -->
            <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                <h2 class="mb-2 text-sm font-medium text-[#706f6c] dark:text-[#A1A09A]">Message</h2>
                <p class="break-words text-base">{{ log.message }}</p>
            </div>

            <!-- Meta -->
            <div class="grid gap-4 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Channel</p>
                    <p class="mt-1 break-words text-sm">{{ log.channel ?? '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">User</p>
                    <p class="mt-1 break-words text-sm" :title="log.user?.email ?? undefined">{{ userLabel }}</p>
                    <p v-if="log.user?.email" class="break-all text-xs text-[#706f6c] dark:text-[#A1A09A]">{{ log.user.email }}</p>
                </div>
                <div>
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Request</p>
                    <!-- Never a live <a href>: this URL is attacker-supplied. -->
                    <p class="mt-1 break-all font-mono text-xs">
                        <span v-if="log.method" class="font-medium">{{ log.method }}</span>
                        {{ log.url ?? (log.method ? '' : '—') }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">IP</p>
                    <p class="mt-1 font-mono text-xs">{{ log.ip ?? '—' }}</p>
                </div>
            </div>

            <!-- Exception origin -->
            <div v-if="log.exception_class || log.file" class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                <h2 class="mb-2 text-sm font-medium text-[#706f6c] dark:text-[#A1A09A]">Exception origin</h2>
                <p v-if="log.exception_class" class="break-all font-medium text-[#f53003] dark:text-[#FF4433]">{{ log.exception_class }}</p>
                <p v-if="log.file" class="mt-1 break-all font-mono text-xs text-[#706f6c] dark:text-[#A1A09A]">
                    {{ log.file }}<template v-if="log.line !== null">:{{ log.line }}</template>
                </p>
            </div>

            <!-- Context -->
            <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-medium text-[#706f6c] dark:text-[#A1A09A]">Context</h2>
                    <button
                        v-if="hasContext || log.context_raw"
                        type="button"
                        class="rounded-md border border-[#19140035] px-3 py-1 text-xs hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                        @click="copyContext"
                    >
                        {{ copied ? 'Copied!' : 'Copy JSON' }}
                    </button>
                </div>

                <p v-if="log.context_raw" class="mb-2 text-xs text-[#f53003] dark:text-[#FF4433]">
                    The stored context is not valid JSON and could not be decoded. The raw value is shown below.
                </p>

                <template v-if="hasContext">
                    <table v-if="scalarEntries.length > 0" class="w-full text-left text-sm">
                        <tbody>
                            <tr v-for="entry in scalarEntries" :key="entry.key" class="border-t border-[#19140012] dark:border-[#3E3E3A]">
                                <th scope="row" class="w-1/3 py-1 pr-3 align-top font-medium">{{ entry.key }}</th>
                                <td class="break-words py-1 align-top">{{ entry.value }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <div
                        class="mt-3 max-h-96 w-full overflow-auto overscroll-contain rounded-lg border border-[#19140035] bg-[#FAFAF9] dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                    >
                        <pre class="min-w-max p-3 font-mono text-xs leading-relaxed text-[#1b1b18] dark:text-[#EDEDEC]">{{ contextJson }}</pre>
                    </div>
                </template>

                <div
                    v-else-if="log.context_raw"
                    class="max-h-96 w-full overflow-auto overscroll-contain rounded-lg border border-[#19140035] bg-[#FAFAF9] dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                >
                    <pre class="min-w-max p-3 font-mono text-xs leading-relaxed text-[#1b1b18] dark:text-[#EDEDEC]">{{ log.context_raw }}</pre>
                </div>

                <p v-else class="text-sm text-[#706f6c] dark:text-[#A1A09A]">No context recorded.</p>
            </div>

            <!-- Stack trace -->
            <StackTrace :trace="log.trace" />
        </div>
    </AppLayout>
</template>
