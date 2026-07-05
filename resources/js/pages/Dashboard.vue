<script setup lang="ts">
import { EXPIRY_PRESETS, type ExpiryPreset, expiryPresetValue } from '@/composables/useExpiry';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

interface UrlRow {
    id: number;
    slug: string;
    short_url: string;
    original_url: string;
    title: string | null;
    click_count: number;
    is_active: boolean;
    has_password: boolean;
    expires_at: string | null;
    max_clicks: number | null;
    created_at: string;
}

interface Paginator {
    data: UrlRow[];
    links: { url: string | null; label: string; active: boolean }[];
    from: number | null;
    to: number | null;
    total: number;
}

const props = defineProps<{
    urls: Paginator;
    filters: { search: string; sort: string };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My Links', href: '/dashboard' }];

// ---- Search & sort (server-driven, debounced) -------------------------------
const search = ref(props.filters.search);
const sort = ref(props.filters.sort);
let searchTimer: number | undefined;

const reload = () => {
    router.get(route('dashboard'), { search: search.value, sort: sort.value }, { preserveState: true, preserveScroll: true, replace: true });
};

watch(search, () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(reload, 300);
});
watch(sort, reload);

// ---- Copy to clipboard ------------------------------------------------------
const copiedId = ref<number | null>(null);
const copy = async (row: UrlRow) => {
    await navigator.clipboard.writeText(row.short_url);
    copiedId.value = row.id;
    window.setTimeout(() => (copiedId.value = null), 1500);
};

// ---- Status helpers ---------------------------------------------------------
const isExpired = (row: UrlRow) => row.expires_at !== null && new Date(row.expires_at) < new Date();

// "Expiring soon" = a future expiry within the next 24 hours.
const expiringSoon = (row: UrlRow) => {
    if (row.expires_at === null) return false;
    const when = new Date(row.expires_at).getTime();
    const now = Date.now();
    return when > now && when - now < 24 * 3600 * 1000;
};

const untilExpiry = (row: UrlRow) => {
    const mins = Math.round((new Date(row.expires_at as string).getTime() - Date.now()) / 60000);
    return mins < 60 ? `${mins}m` : `${Math.round(mins / 60)}h`;
};

const relative = (iso: string) => {
    const diff = (Date.now() - new Date(iso).getTime()) / 1000;
    const units: [number, string][] = [
        [60, 'second'],
        [60, 'minute'],
        [24, 'hour'],
        [30, 'day'],
        [12, 'month'],
        [Number.POSITIVE_INFINITY, 'year'],
    ];
    let value = diff;
    for (const [size, name] of units) {
        if (value < size) {
            const v = Math.floor(value);
            return `${v} ${name}${v === 1 ? '' : 's'} ago`;
        }
        value /= size;
    }
    return '';
};

// ---- Edit modal -------------------------------------------------------------
const editing = ref<UrlRow | null>(null);
const editForm = useForm({
    title: '' as string | null,
    expires_at: '' as string,
    password: '',
    remove_password: false,
    is_active: true,
    max_clicks: null as number | null,
});

const toLocalInput = (iso: string | null) => (iso ? new Date(iso).toISOString().slice(0, 16) : '');

const openEdit = (row: UrlRow) => {
    editing.value = row;
    editForm.clearErrors();
    editForm.title = row.title ?? '';
    editForm.expires_at = toLocalInput(row.expires_at);
    editForm.password = '';
    editForm.remove_password = false;
    editForm.is_active = row.is_active;
    editForm.max_clicks = row.max_clicks;
};

const setEditExpiry = (preset: ExpiryPreset) => {
    editForm.expires_at = expiryPresetValue(preset);
};

const submitEdit = () => {
    if (!editing.value) return;
    editForm.put(route('urls.update', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
    });
};

// ---- Toggle & delete --------------------------------------------------------
const toggle = (row: UrlRow) => router.patch(route('urls.toggle', row.id), {}, { preserveScroll: true });

const destroy = (row: UrlRow) => {
    if (window.confirm('Are you sure? This will permanently delete the link and all its analytics data.')) {
        router.delete(route('urls.destroy', row.id), { preserveScroll: true });
    }
};

// ---- QR code modal ----------------------------------------------------------
const qrRow = ref<UrlRow | null>(null);
const qr = ref({ size: 300, color: '000000', bg: 'ffffff', format: 'svg', logo: false });
const qrBust = ref(0); // bump to force the preview <img> to reload after logo changes

const qrQuery = () => ({
    url: qrRow.value!.id,
    size: qr.value.size,
    color: qr.value.color,
    bg: qr.value.bg,
    format: qr.value.format,
    logo: qr.value.logo,
    v: qrBust.value,
});
const qrSrc = () => route('urls.qr', qrQuery());
const qrDownload = () => route('urls.qr.download', qrQuery());

const openQr = (row: UrlRow) => {
    qrRow.value = row;
    qr.value = { size: 300, color: '000000', bg: 'ffffff', format: 'svg', logo: false };
    qrBust.value++;
};

const uploadLogo = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file || !qrRow.value) return;
    router.post(
        route('urls.qr.logo.store', qrRow.value.id),
        { logo: file },
        {
            preserveScroll: true,
            onSuccess: () => {
                qr.value.logo = true;
                qrBust.value++;
            },
        },
    );
};

const removeLogo = () => {
    if (!qrRow.value) return;
    router.delete(route('urls.qr.logo.destroy', qrRow.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            qr.value.logo = false;
            qrBust.value++;
        },
    });
};
</script>

<template>
    <Head title="My Links" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4">
            <!-- Header: title + create + search + sort -->
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h1 class="text-2xl font-semibold">My Links</h1>
                <div class="flex items-center gap-2">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Search links…"
                        class="rounded-md border border-[#19140035] bg-white px-3 py-1.5 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                    />
                    <select
                        v-model="sort"
                        class="rounded-md border border-[#19140035] bg-white px-3 py-1.5 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                    >
                        <option value="newest">Newest</option>
                        <option value="oldest">Oldest</option>
                        <option value="most_clicks">Most clicks</option>
                        <option value="least_clicks">Least clicks</option>
                    </select>
                    <Link
                        :href="route('home')"
                        class="rounded-md border border-black bg-[#1b1b18] px-4 py-1.5 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                    >
                        + New link
                    </Link>
                </div>
            </div>

            <!-- Empty state -->
            <div
                v-if="urls.data.length === 0"
                class="flex flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-[#19140035] p-12 text-center dark:border-[#3E3E3A]"
            >
                <p class="text-lg font-medium">No links yet</p>
                <p class="mt-1 text-sm text-[#706f6c] dark:text-[#A1A09A]">Create your first short link!</p>
                <Link
                    :href="route('home')"
                    class="mt-4 rounded-md border border-black bg-[#1b1b18] px-5 py-2 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                >
                    Create a link
                </Link>
            </div>

            <!-- Links list -->
            <div v-else class="flex flex-col gap-3">
                <div
                    v-for="row in urls.data"
                    :key="row.id"
                    class="flex flex-col gap-2 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <a
                                :href="row.short_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-medium text-[#f53003] hover:underline dark:text-[#FF4433]"
                            >
                                {{ row.short_url }}
                            </a>
                            <button type="button" class="text-xs text-[#706f6c] hover:underline dark:text-[#A1A09A]" @click="copy(row)">
                                {{ copiedId === row.id ? 'Copied!' : 'Copy' }}
                            </button>
                            <!-- Status badges -->
                            <span
                                v-if="!row.is_active"
                                class="rounded-full bg-gray-200 px-2 py-0.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200"
                                >Inactive</span
                            >
                            <span
                                v-if="isExpired(row)"
                                class="rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-700 dark:bg-red-950 dark:text-red-300"
                                >Expired</span
                            >
                            <span
                                v-else-if="expiringSoon(row)"
                                class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-950 dark:text-amber-300"
                                >Expires in {{ untilExpiry(row) }}</span
                            >
                            <span
                                v-if="row.has_password"
                                class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-700 dark:bg-amber-950 dark:text-amber-300"
                                >🔒 Protected</span
                            >
                        </div>
                        <p v-if="row.title" class="truncate text-sm font-medium">{{ row.title }}</p>
                        <p class="truncate text-sm text-[#706f6c] dark:text-[#A1A09A]" :title="row.original_url">{{ row.original_url }}</p>
                        <p class="mt-1 text-xs text-[#706f6c] dark:text-[#A1A09A]">
                            {{ row.click_count }} click{{ row.click_count === 1 ? '' : 's' }} · created {{ relative(row.created_at) }}
                        </p>
                    </div>

                    <!-- Actions -->
                    <div class="flex shrink-0 items-center gap-2 text-sm">
                        <button
                            type="button"
                            class="rounded-md border border-[#19140035] px-3 py-1 hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                            @click="openEdit(row)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-[#19140035] px-3 py-1 hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                            @click="openQr(row)"
                        >
                            QR
                        </button>
                        <Link
                            :href="route('urls.analytics', row.id)"
                            class="rounded-md border border-[#19140035] px-3 py-1 hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                        >
                            Analytics
                        </Link>
                        <button
                            type="button"
                            class="rounded-md border border-[#19140035] px-3 py-1 hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                            @click="toggle(row)"
                        >
                            {{ row.is_active ? 'Deactivate' : 'Activate' }}
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-red-300 px-3 py-1 text-red-600 hover:bg-red-50 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-950"
                            @click="destroy(row)"
                        >
                            Delete
                        </button>
                    </div>
                </div>

                <!-- Pagination -->
                <div class="mt-2 flex items-center justify-between text-sm text-[#706f6c] dark:text-[#A1A09A]">
                    <span>Showing {{ urls.from ?? 0 }}–{{ urls.to ?? 0 }} of {{ urls.total }} links</span>
                    <div class="flex gap-1">
                        <template v-for="(link, i) in urls.links" :key="i">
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
                                <span v-html="link.label" />
                            </Link>
                            <span v-else class="rounded-md px-3 py-1 opacity-40" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit modal -->
        <div v-if="editing" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="editing = null">
            <div class="w-full max-w-md rounded-xl bg-white p-6 dark:bg-[#161615]">
                <h2 class="text-lg font-semibold">Edit link</h2>
                <p class="mt-1 truncate text-sm text-[#706f6c] dark:text-[#A1A09A]">{{ editing.short_url }}</p>

                <form class="mt-4 flex flex-col gap-3" @submit.prevent="submitEdit">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Title</label>
                        <input
                            v-model="editForm.title"
                            type="text"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Expires at</label>
                        <div class="mb-2 flex flex-wrap gap-1">
                            <button
                                v-for="preset in EXPIRY_PRESETS"
                                :key="preset.key"
                                type="button"
                                class="rounded-full border border-[#19140035] px-3 py-0.5 text-xs hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                                @click="setEditExpiry(preset.key)"
                            >
                                {{ preset.label }}
                            </button>
                        </div>
                        <input
                            v-model="editForm.expires_at"
                            type="datetime-local"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                        />
                        <p v-if="editForm.errors.expires_at" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ editForm.errors.expires_at }}</p>
                        <p class="mt-1 text-xs text-[#706f6c] dark:text-[#A1A09A]">Set a future date to extend or reactivate an expired link.</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Password</label>
                        <input
                            v-model="editForm.password"
                            type="password"
                            :disabled="editForm.remove_password"
                            placeholder="Leave blank to keep unchanged"
                            autocomplete="new-password"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm disabled:opacity-50 dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                        />
                        <p v-if="editForm.errors.password" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ editForm.errors.password }}</p>
                        <label v-if="editing?.has_password" class="mt-1 flex items-center gap-2 text-sm text-[#706f6c] dark:text-[#A1A09A]">
                            <input v-model="editForm.remove_password" type="checkbox" class="rounded" />
                            Remove password protection
                        </label>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Max clicks</label>
                        <input
                            v-model="editForm.max_clicks"
                            type="number"
                            min="1"
                            placeholder="Unlimited"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#0a0a0a]"
                        />
                        <p v-if="editForm.errors.max_clicks" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ editForm.errors.max_clicks }}</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="editForm.is_active" type="checkbox" class="rounded" />
                        Active
                    </label>

                    <div class="mt-2 flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-md border border-[#19140035] px-4 py-2 text-sm dark:border-[#3E3E3A]"
                            @click="editing = null"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-md border border-black bg-[#1b1b18] px-4 py-2 text-sm font-medium text-white hover:bg-black disabled:opacity-60 dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                        >
                            Save
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- QR code modal -->
        <div v-if="qrRow" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="qrRow = null">
            <div class="w-full max-w-md rounded-xl bg-white p-6 dark:bg-[#161615]">
                <h2 class="text-lg font-semibold">QR code</h2>
                <p class="mt-1 truncate text-sm text-[#706f6c] dark:text-[#A1A09A]">{{ qrRow.short_url }}</p>

                <div class="mt-4 flex justify-center rounded-lg border border-[#19140020] p-4 dark:border-[#3E3E3A]">
                    <img :src="qrSrc()" alt="QR code" class="h-48 w-48" />
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                    <label class="flex flex-col gap-1">
                        Size: {{ qr.size }}px
                        <input v-model.number="qr.size" type="range" min="100" max="1000" step="50" />
                    </label>
                    <label class="flex flex-col gap-1">
                        Format
                        <select v-model="qr.format" class="rounded-md border border-[#19140035] px-2 py-1 dark:border-[#3E3E3A] dark:bg-[#0a0a0a]">
                            <option value="svg">SVG</option>
                            <option value="png">PNG</option>
                        </select>
                    </label>
                    <label class="flex items-center gap-2">
                        Foreground
                        <input v-model="qr.color" type="color" @input="qr.color = qr.color.replace('#', '')" />
                    </label>
                    <label class="flex items-center gap-2">
                        Background
                        <input v-model="qr.bg" type="color" @input="qr.bg = qr.bg.replace('#', '')" />
                    </label>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input v-model="qr.logo" type="checkbox" class="rounded" />
                        Center logo
                    </label>
                    <label class="cursor-pointer rounded-md border border-[#19140035] px-3 py-1 dark:border-[#3E3E3A]">
                        Upload logo
                        <input type="file" accept="image/png,image/jpeg,image/svg+xml" class="hidden" @change="uploadLogo" />
                    </label>
                    <button type="button" class="rounded-md border border-[#19140035] px-3 py-1 dark:border-[#3E3E3A]" @click="removeLogo">
                        Remove logo
                    </button>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-md border border-[#19140035] px-4 py-2 text-sm dark:border-[#3E3E3A]" @click="qrRow = null">
                        Close
                    </button>
                    <a
                        :href="qrDownload()"
                        class="rounded-md border border-black bg-[#1b1b18] px-4 py-2 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                    >
                        Download
                    </a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
