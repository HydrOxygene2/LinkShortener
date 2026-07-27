<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';

interface LogUser {
    id: number;
    name: string | null;
    email: string | null;
    deleted: boolean;
}

interface LogRow {
    id: number;
    level: string;
    level_name: string;
    message: string;
    channel: string | null;
    exception_class: string | null;
    method: string | null;
    url: string | null;
    ip: string | null;
    user: LogUser | null;
    has_context: boolean;
    has_trace: boolean;
    created_at: string;
}

interface Paginator {
    data: LogRow[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

interface LogFilterState {
    search: string;
    level: string;
    channel: string;
    method: string;
    user: string;
    url: string;
    range: string;
    from: string;
    to: string;
    sort: string;
}

const props = defineProps<{
    logs: Paginator;
    filters: LogFilterState;
    levels: string[];
    ranges: string[];
    methods: string[];
    channels: string[];
    hasAnyLogs: boolean;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin', href: '/admin' },
    { title: 'Logs', href: '/admin/logs' },
];

// Must match LogQueryService's default range, which is what the server falls
// back to for any unrecognised value.
const DEFAULT_RANGE = '30d';

// ---- Filter state (seeded from the server, every value a string) -------------
const search = ref(props.filters.search);
const level = ref(props.filters.level);
const channel = ref(props.filters.channel);
const method = ref(props.filters.method);
const user = ref(props.filters.user);
const url = ref(props.filters.url);
const range = ref(props.filters.range);
const from = ref(props.filters.from);
const to = ref(props.filters.to);
// `sort` is part of the contract but has no control on this screen yet; it is
// carried through every request so a sorted URL survives filtering.
const sort = ref(props.filters.sort);

const query = () => ({
    search: search.value,
    level: level.value,
    channel: channel.value,
    method: method.value,
    user: user.value,
    url: url.value,
    range: range.value,
    from: from.value,
    to: to.value,
    sort: sort.value,
});

let timer: number | undefined;
// Set while we rewrite several refs at once (Clear filters) so the debounced
// text watcher does not queue a second, redundant request.
let suppress = false;

const submit = () => {
    window.clearTimeout(timer);
    timer = undefined;
    router.get(route('admin.logs.index'), query(), { preserveState: true, preserveScroll: true, replace: true });
};

const submitDebounced = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(submit, 300);
};

// Without this, typing and then opening a log within 300ms fires a list request
// from an unmounted component and yanks the admin straight back to the list.
onUnmounted(() => window.clearTimeout(timer));

// Text inputs debounce; selects and dates fire immediately from their handlers.
watch([search, url, user], () => {
    if (suppress) return;
    submitDebounced();
});

const setRange = (value: string) => {
    range.value = value;
    from.value = '';
    to.value = '';
    submit();
};

// Touching a date input means the preset no longer describes the window.
const onDateInput = () => {
    range.value = 'custom';
    submit();
};

const clearFilters = async () => {
    suppress = true;
    search.value = '';
    level.value = '';
    channel.value = '';
    method.value = '';
    user.value = '';
    url.value = '';
    // The server normalises an unknown range to 30d, so reset to 30d rather than
    // '' — otherwise no preset pill is highlighted while a 30-day window is
    // actually in force, and the pill row disagrees with the rows on screen.
    range.value = DEFAULT_RANGE;
    from.value = '';
    to.value = '';
    await nextTick();
    suppress = false;
    submit();
};

// ---- Secondary filters ------------------------------------------------------
const secondaryValues = computed(() => [channel.value, method.value, user.value, url.value]);
const secondaryCount = computed(() => secondaryValues.value.filter((v) => v !== '').length);
// Open on arrival when a shared URL carries secondary filters, so nothing is hidden.
const secondaryOpen = ref([props.filters.channel, props.filters.method, props.filters.user, props.filters.url].some((v) => v !== ''));

// `sort` is deliberately excluded: it is not something "Clear filters" resets.
// The default range is excluded too, so the button does not offer to clear the
// state the page already arrives in.
const hasAnyFilter = computed(
    () =>
        [search.value, level.value, channel.value, method.value, user.value, url.value, from.value, to.value].some((v) => v !== '') ||
        (range.value !== '' && range.value !== DEFAULT_RANGE),
);

// ---- Presentation helpers ---------------------------------------------------
const RANGE_LABELS: Record<string, string> = {
    today: 'Today',
    '7d': '7d',
    '30d': '30d',
    '90d': '90d',
    all: 'All',
    custom: 'Custom',
};
const rangeLabel = (key: string) => RANGE_LABELS[key] ?? key;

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
const levelClass = (value: string) => LEVEL_CLASSES[value.toLowerCase()] ?? 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200';

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const pad = (n: number) => String(n).padStart(2, '0');

// Timestamps are stored and displayed in UTC — never converted to local time.
const utcCompact = (iso: string) => {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return `${MONTHS[d.getUTCMonth()]} ${pad(d.getUTCDate())} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())}`;
};
const utcFull = (iso: string) => {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())} UTC`;
};

const shortClass = (fqcn: string) => fqcn.split('\\').pop() ?? fqcn;

const userLabel = (row: LogRow) => {
    if (row.user === null) return 'System';
    if (row.user.deleted) return `Deleted user #${row.user.id}`;
    return row.user.name ?? `User #${row.user.id}`;
};

const inputClass =
    'w-full rounded-md border border-[#19140035] bg-white px-3 py-1.5 text-sm dark:border-[#3E3E3A] dark:bg-[#161615] dark:text-[#EDEDEC]';
</script>

<template>
    <Head title="Logs" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <h1 class="text-2xl font-semibold">Logs</h1>
                <p class="text-sm text-[#706f6c] dark:text-[#A1A09A]">All times shown in UTC</p>
            </div>

            <!-- Nothing has ever been logged: no filter bar would help here. -->
            <div
                v-if="!hasAnyLogs"
                class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-[#19140035] p-12 text-center dark:border-[#3E3E3A]"
            >
                <p class="text-lg font-medium">No logs recorded</p>
                <p class="mt-1 max-w-md text-sm text-[#706f6c] dark:text-[#A1A09A]">
                    Application errors and warnings will appear here as soon as they are written to the database log channel.
                </p>
            </div>

            <template v-else>
                <!-- Filter bar -->
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="font-medium">Search</span>
                            <input v-model="search" type="search" placeholder="Message or context…" :class="inputClass" />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="font-medium">Level</span>
                            <select v-model="level" :class="inputClass" @change="submit">
                                <option value="">All levels</option>
                                <option v-for="l in levels" :key="l" :value="l">{{ l }}</option>
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="font-medium">From</span>
                            <input v-model="from" type="date" :class="inputClass" @change="onDateInput" />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="font-medium">To</span>
                            <input v-model="to" type="date" :class="inputClass" @change="onDateInput" />
                        </label>
                    </div>

                    <div class="mt-3 flex flex-wrap gap-1">
                        <button
                            v-for="r in ranges"
                            :key="r"
                            type="button"
                            class="rounded-md border px-3 py-1 text-sm"
                            :class="
                                range === r
                                    ? 'border-black bg-[#1b1b18] text-white dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]'
                                    : 'border-[#19140035] dark:border-[#3E3E3A]'
                            "
                            @click="setRange(r)"
                        >
                            {{ rangeLabel(r) }}
                        </button>
                    </div>

                    <Collapsible v-model:open="secondaryOpen" class="mt-3">
                        <div class="flex items-center justify-between gap-2">
                            <CollapsibleTrigger class="flex items-center gap-2 rounded-md px-1 py-0.5 text-sm font-medium hover:underline">
                                <span aria-hidden="true" class="text-[#706f6c] dark:text-[#A1A09A]">{{ secondaryOpen ? '▾' : '▸' }}</span>
                                <span>More filters</span>
                                <span
                                    v-if="secondaryCount > 0"
                                    class="rounded-full bg-[#1b1b18] px-2 py-0.5 text-xs text-white dark:bg-[#eeeeec] dark:text-[#1C1C1A]"
                                >
                                    {{ secondaryCount }}
                                </span>
                            </CollapsibleTrigger>

                            <button
                                v-if="hasAnyFilter"
                                type="button"
                                class="rounded-md border border-[#19140035] px-3 py-1 text-xs hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                                @click="clearFilters"
                            >
                                Clear filters
                            </button>
                        </div>

                        <CollapsibleContent>
                            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium">Channel</span>
                                    <select v-model="channel" :class="inputClass" @change="submit">
                                        <option value="">All channels</option>
                                        <option v-for="c in channels" :key="c" :value="c">{{ c }}</option>
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium">Method</span>
                                    <select v-model="method" :class="inputClass" @change="submit">
                                        <option value="">Any method</option>
                                        <option v-for="m in methods" :key="m" :value="m">{{ m }}</option>
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium">User</span>
                                    <input v-model="user" type="text" placeholder="Name, email or id…" :class="inputClass" />
                                </label>
                                <label class="flex flex-col gap-1 text-sm">
                                    <span class="font-medium">URL</span>
                                    <input v-model="url" type="text" placeholder="/some/path" :class="inputClass" />
                                </label>
                            </div>
                        </CollapsibleContent>
                    </Collapsible>
                </div>

                <!-- Filters exclude everything -->
                <div
                    v-if="logs.data.length === 0"
                    class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-[#19140035] p-12 text-center dark:border-[#3E3E3A]"
                >
                    <p class="text-lg font-medium">No logs match these filters</p>
                    <p class="mt-1 text-sm text-[#706f6c] dark:text-[#A1A09A]">Try widening the date range or clearing the search.</p>
                    <button
                        type="button"
                        class="mt-4 rounded-md border border-black bg-[#1b1b18] px-5 py-2 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                        @click="clearFilters"
                    >
                        Clear filters
                    </button>
                </div>

                <template v-else>
                    <div class="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                        <table class="w-full text-left text-sm">
                            <thead class="text-[#706f6c] dark:text-[#A1A09A]">
                                <tr class="border-b border-[#19140035] dark:border-[#3E3E3A]">
                                    <th scope="col" class="whitespace-nowrap px-3 py-2 font-medium">Time (UTC)</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Level</th>
                                    <th scope="col" class="px-3 py-2 font-medium">Message</th>
                                    <th scope="col" class="hidden px-3 py-2 font-medium lg:table-cell">Channel</th>
                                    <th scope="col" class="hidden px-3 py-2 font-medium lg:table-cell">Request</th>
                                    <th scope="col" class="hidden px-3 py-2 font-medium sm:table-cell">User</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in logs.data"
                                    :key="row.id"
                                    class="border-t border-[#19140012] hover:bg-black/[0.02] dark:border-[#3E3E3A] dark:hover:bg-white/[0.03]"
                                >
                                    <td
                                        class="whitespace-nowrap px-3 py-2 align-top text-[#706f6c] dark:text-[#A1A09A]"
                                        :title="utcFull(row.created_at)"
                                    >
                                        {{ utcCompact(row.created_at) }}
                                    </td>
                                    <td class="px-3 py-2 align-top">
                                        <span class="rounded-full px-2 py-0.5 text-xs" :class="levelClass(row.level)">{{ row.level_name }}</span>
                                    </td>
                                    <td class="max-w-[28rem] px-3 py-2 align-top">
                                        <Link
                                            :href="route('admin.logs.show', row.id)"
                                            class="block truncate font-medium text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"
                                            :title="row.message"
                                        >
                                            {{ row.message }}
                                        </Link>
                                        <p
                                            v-if="row.exception_class"
                                            class="truncate text-xs text-[#f53003] dark:text-[#FF4433]"
                                            :title="row.exception_class"
                                        >
                                            {{ shortClass(row.exception_class) }}
                                        </p>
                                        <p
                                            v-if="row.has_trace || row.has_context"
                                            class="mt-0.5 flex gap-1 text-[10px] text-[#706f6c] dark:text-[#A1A09A]"
                                        >
                                            <span v-if="row.has_context" class="rounded border border-[#19140035] px-1 dark:border-[#3E3E3A]"
                                                >context</span
                                            >
                                            <span v-if="row.has_trace" class="rounded border border-[#19140035] px-1 dark:border-[#3E3E3A]"
                                                >trace</span
                                            >
                                        </p>
                                    </td>
                                    <td class="hidden max-w-[16rem] px-3 py-2 align-top lg:table-cell">
                                        <div class="truncate text-[#706f6c] dark:text-[#A1A09A]">{{ row.channel ?? '—' }}</div>
                                    </td>
                                    <td class="hidden max-w-[16rem] px-3 py-2 align-top lg:table-cell">
                                        <div v-if="row.method || row.url" class="truncate" :title="`${row.method ?? ''} ${row.url ?? ''}`.trim()">
                                            <span v-if="row.method" class="font-mono text-xs">{{ row.method }}</span>
                                            <span class="text-[#706f6c] dark:text-[#A1A09A]"> {{ row.url ?? '' }}</span>
                                        </div>
                                        <div v-else class="text-[#706f6c] dark:text-[#A1A09A]">—</div>
                                    </td>
                                    <td class="hidden max-w-[16rem] px-3 py-2 align-top sm:table-cell">
                                        <div class="truncate" :title="row.user?.email ?? undefined">{{ userLabel(row) }}</div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="mt-2 flex items-center justify-between text-sm text-[#706f6c] dark:text-[#A1A09A]">
                        <span>Showing {{ logs.from ?? 0 }}–{{ logs.to ?? 0 }} of {{ logs.total }} entries</span>
                        <div class="flex gap-1">
                            <template v-for="(link, i) in logs.links" :key="i">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    class="rounded-md border border-[#19140035] px-3 py-1 dark:border-[#3E3E3A]"
                                    :class="
                                        link.active
                                            ? 'bg-[#1b1b18] text-white dark:bg-[#eeeeec] dark:text-[#1C1C1A]'
                                            : 'hover:bg-black/5 dark:hover:bg-white/10'
                                    "
                                >
                                    <!-- eslint-disable-next-line vue/no-v-html -- Laravel emits &laquo;/&raquo; entities in link labels; never used for log data. -->
                                    <span v-html="link.label" />
                                </Link>
                                <!-- eslint-disable-next-line vue/no-v-html -- same: paginator label only. -->
                                <span v-else class="rounded-md px-3 py-1 opacity-40" v-html="link.label" />
                            </template>
                        </div>
                    </div>
                </template>
            </template>
        </div>
    </AppLayout>
</template>
