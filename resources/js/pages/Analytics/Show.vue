<script setup lang="ts">
import ChartCanvas from '@/components/ChartCanvas.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Breakdown {
    label: string;
    clicks: number;
    percentage: number;
}

const props = defineProps<{
    url: { id: number; slug: string; short_url: string; original_url: string; title: string | null };
    range: string;
    summary: { total: number; unique_visitors: number; avg_per_day: number; top_referrer: string; top_country: string | null };
    clicksOverTime: { date: string; clicks: number }[];
    referrers: { domain: string; clicks: number }[];
    browsers: Breakdown[];
    os: Breakdown[];
    devices: Breakdown[];
    countries: { country: string; name: string; clicks: number }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Links', href: '/dashboard' },
    { title: 'Analytics', href: '#' },
];

const ranges = [
    { key: 'today', label: 'Today' },
    { key: '7d', label: '7d' },
    { key: '30d', label: '30d' },
    { key: '90d', label: '90d' },
    { key: 'all', label: 'All' },
];

const setRange = (range: string) => {
    router.get(route('urls.analytics', props.url.id), { range }, { preserveState: true, preserveScroll: true });
};

const PALETTE = ['#f53003', '#1b1b18', '#706f6c', '#f8b803', '#93c5fd', '#c4b5fd', '#fb7185', '#34d399'];

const lineData = computed(() => ({
    labels: props.clicksOverTime.map((p) => p.date),
    datasets: [
        {
            label: 'Clicks',
            data: props.clicksOverTime.map((p) => p.clicks),
            borderColor: '#f53003',
            backgroundColor: 'rgba(245,48,3,0.1)',
            fill: true,
            tension: 0.3,
        },
    ],
}));

const doughnut = (rows: Breakdown[]) => ({
    labels: rows.map((r) => r.label),
    datasets: [{ data: rows.map((r) => r.clicks), backgroundColor: PALETTE }],
});
</script>

<template>
    <Head :title="`Analytics — ${url.slug}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4">
            <!-- Header -->
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold">{{ url.title || url.slug }}</h1>
                    <a
                        :href="url.short_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-sm text-[#f53003] hover:underline dark:text-[#FF4433]"
                        >{{ url.short_url }}</a
                    >
                    <p class="truncate text-sm text-[#706f6c] dark:text-[#A1A09A]">{{ url.original_url }}</p>
                </div>
                <div class="flex flex-wrap gap-1">
                    <button
                        v-for="r in ranges"
                        :key="r.key"
                        type="button"
                        class="rounded-md border px-3 py-1 text-sm"
                        :class="
                            range === r.key
                                ? 'border-black bg-[#1b1b18] text-white dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]'
                                : 'border-[#19140035] dark:border-[#3E3E3A]'
                        "
                        @click="setRange(r.key)"
                    >
                        {{ r.label }}
                    </button>
                </div>
            </div>

            <!-- Summary cards -->
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Total clicks</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.total }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Unique visitors</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.unique_visitors }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Avg / day</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.avg_per_day }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Top country</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.top_country ?? '—' }}</p>
                </div>
            </div>

            <!-- Empty state -->
            <div v-if="summary.total === 0" class="rounded-xl border border-dashed border-[#19140035] p-12 text-center dark:border-[#3E3E3A]">
                <p class="text-lg font-medium">No clicks yet</p>
                <p class="mt-1 text-sm text-[#706f6c] dark:text-[#A1A09A]">Share this link to start seeing analytics.</p>
            </div>

            <template v-else>
                <!-- Clicks over time -->
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <h2 class="mb-3 text-sm font-medium">Clicks over time</h2>
                    <ChartCanvas type="line" :data="lineData" />
                </div>

                <!-- Doughnuts -->
                <div class="grid gap-4 md:grid-cols-3">
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Browsers</h2>
                        <ChartCanvas type="doughnut" :data="doughnut(browsers)" />
                    </div>
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Operating systems</h2>
                        <ChartCanvas type="doughnut" :data="doughnut(os)" />
                    </div>
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Devices</h2>
                        <ChartCanvas type="doughnut" :data="doughnut(devices)" />
                    </div>
                </div>

                <!-- Referrers + countries tables -->
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Top referrers</h2>
                        <table class="w-full text-sm">
                            <tbody>
                                <tr v-for="r in referrers" :key="r.domain" class="border-t border-[#19140012] dark:border-[#3E3E3A]">
                                    <td class="py-1">{{ r.domain }}</td>
                                    <td class="py-1 text-right font-medium">{{ r.clicks }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Top countries</h2>
                        <table class="w-full text-sm">
                            <tbody>
                                <tr v-for="c in countries" :key="c.country" class="border-t border-[#19140012] dark:border-[#3E3E3A]">
                                    <td class="py-1">{{ c.name }} ({{ c.country }})</td>
                                    <td class="py-1 text-right font-medium">{{ c.clicks }}</td>
                                </tr>
                                <tr v-if="countries.length === 0">
                                    <td class="py-1 text-[#706f6c] dark:text-[#A1A09A]">No location data</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
