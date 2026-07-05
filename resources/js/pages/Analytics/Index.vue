<script setup lang="ts">
import ChartCanvas from '@/components/ChartCanvas.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    range: string;
    summary: {
        total_links: number;
        total_clicks: number;
        unique_visitors: number;
        avg_per_link: number;
        best_link: { slug: string; clicks: number } | null;
    };
    clicksOverTime: { date: string; clicks: number }[];
    topLinks: { id: number; slug: string; title: string | null; original_url: string; clicks: number }[];
    recent: {
        slug: string;
        title: string | null;
        country: string | null;
        browser: string | null;
        device_type: string | null;
        referrer_domain: string | null;
        created_at: string;
    }[];
    referrers: { domain: string; clicks: number }[];
    countries: { country: string; name: string; clicks: number }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Analytics', href: '/analytics' }];

const ranges = [
    { key: 'today', label: 'Today' },
    { key: '7d', label: '7d' },
    { key: '30d', label: '30d' },
    { key: '90d', label: '90d' },
    { key: 'all', label: 'All' },
];

const setRange = (range: string) => router.get(route('analytics'), { range }, { preserveState: true, preserveScroll: true });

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

const relative = (iso: string) => {
    const diff = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    if (diff < 60) return `${Math.floor(diff)}s ago`;
    if (diff < 3600) return `${Math.floor(diff / 60)}m ago`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}h ago`;
    return `${Math.floor(diff / 86400)}d ago`;
};
</script>

<template>
    <Head title="Analytics overview" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-semibold">Analytics Overview</h1>
                    <Link :href="route('dashboard')" class="text-sm text-[#706f6c] hover:underline dark:text-[#A1A09A]">My Links</Link>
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
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Total links</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.total_links }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Total clicks</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.total_clicks }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Unique visitors</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.unique_visitors }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Avg / link</p>
                    <p class="mt-1 text-2xl font-semibold">{{ summary.avg_per_link }}</p>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Best link</p>
                    <p class="mt-1 truncate text-lg font-semibold">
                        {{ summary.best_link ? `${summary.best_link.slug} (${summary.best_link.clicks})` : '—' }}
                    </p>
                </div>
            </div>

            <!-- Empty state -->
            <div v-if="summary.total_links === 0" class="rounded-xl border border-dashed border-[#19140035] p-12 text-center dark:border-[#3E3E3A]">
                <p class="text-lg font-medium">Create your first link to start seeing analytics</p>
                <Link
                    :href="route('home')"
                    class="mt-4 inline-block rounded-md border border-black bg-[#1b1b18] px-5 py-2 text-sm font-medium text-white dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]"
                    >Create a link</Link
                >
            </div>

            <template v-else>
                <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <h2 class="mb-3 text-sm font-medium">Clicks over time (all links)</h2>
                    <ChartCanvas type="line" :data="lineData" />
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <!-- Top performing links -->
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Top performing links</h2>
                        <table class="w-full text-sm">
                            <tbody>
                                <tr v-for="link in topLinks" :key="link.id" class="border-t border-[#19140012] dark:border-[#3E3E3A]">
                                    <td class="py-1">
                                        <Link :href="route('urls.analytics', link.id)" class="text-[#f53003] hover:underline dark:text-[#FF4433]">{{
                                            link.title || link.slug
                                        }}</Link>
                                    </td>
                                    <td class="py-1 text-right font-medium">{{ link.clicks }}</td>
                                </tr>
                                <tr v-if="topLinks.length === 0">
                                    <td class="py-1 text-[#706f6c] dark:text-[#A1A09A]">No clicks yet</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Recent activity -->
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Recent activity</h2>
                        <ul class="flex flex-col gap-1 text-sm">
                            <li v-for="(c, i) in recent" :key="i" class="border-t border-[#19140012] py-1 dark:border-[#3E3E3A]">
                                <span class="font-medium">{{ c.slug }}</span>
                                <span class="text-[#706f6c] dark:text-[#A1A09A]">
                                    · {{ c.country ?? '??' }} · {{ c.browser ?? 'Unknown' }} · {{ c.device_type ?? '?' }} ·
                                    {{ c.referrer_domain ?? 'direct' }} · {{ relative(c.created_at) }}
                                </span>
                            </li>
                            <li v-if="recent.length === 0" class="py-1 text-[#706f6c] dark:text-[#A1A09A]">No activity yet</li>
                        </ul>
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h2 class="mb-3 text-sm font-medium">Traffic sources</h2>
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
