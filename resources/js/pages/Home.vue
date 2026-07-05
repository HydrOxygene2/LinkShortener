<script setup lang="ts">
import { EXPIRY_PRESETS, type ExpiryPreset, expiryPresetValue } from '@/composables/useExpiry';
import type { SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage<SharedData>();

// Guest-created links from the current session (empty for authenticated users).
withDefaults(defineProps<{ guestLinks?: string[] }>(), { guestLinks: () => [] });

// The shorten form. Advanced fields are optional and hidden by default.
const form = useForm({
    original_url: '',
    custom_slug: '',
    title: '',
    expires_at: '',
    password: '',
});

const showAdvanced = ref(false);
const autoSubmit = ref(false);
const copied = ref(false);

// ---- Live custom-slug preview & availability check --------------------------
// Same format the server enforces: letters/numbers/hyphens, must start & end
// with an alphanumeric character.
const SLUG_REGEX = /^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/;

type SlugStatus = 'idle' | 'invalid' | 'checking' | 'available' | 'taken' | 'reserved';
const slugStatus = ref<SlugStatus>('idle');
let slugTimer: number | undefined;

// Full short URL as it would look, updated live as the user types.
const slugPreview = computed(() => `${window.location.origin}/${form.custom_slug || '{slug}'}`);

watch(
    () => form.custom_slug,
    (value) => {
        window.clearTimeout(slugTimer);
        const slug = value.trim();

        if (slug === '') {
            slugStatus.value = 'idle';
            return;
        }
        if (slug.length < 3 || slug.length > 20 || !SLUG_REGEX.test(slug)) {
            slugStatus.value = 'invalid';
            return;
        }

        slugStatus.value = 'checking';
        // Debounce the network call while the user is still typing.
        slugTimer = window.setTimeout(async () => {
            try {
                const res = await fetch(route('slugs.available', { slug }), {
                    headers: { Accept: 'application/json' },
                });
                const data: { available: boolean; reason: string | null } = await res.json();
                // Ignore stale responses if the input changed meanwhile.
                if (form.custom_slug.trim() !== slug) {
                    return;
                }
                slugStatus.value = data.available ? 'available' : data.reason === 'reserved' ? 'reserved' : 'taken';
            } catch {
                slugStatus.value = 'idle';
            }
        }, 400);
    },
);

// Quick expiry presets set the datetime-local field (or clear it for "never").
const setExpiry = (preset: ExpiryPreset) => {
    form.expires_at = expiryPresetValue(preset);
};

// The freshly created short URL is flashed back after a successful submit.
const shortUrl = computed<string | null>(() => page.props.flash?.short_url ?? null);

const submit = () => {
    form.post(route('urls.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            showAdvanced.value = false;
        },
    });
};

// Paste detection: when "auto-submit on paste" is enabled and a URL is pasted,
// submit automatically once the input value has updated.
const onPaste = () => {
    if (!autoSubmit.value) {
        return;
    }
    window.setTimeout(() => {
        if (form.original_url.trim() !== '') {
            submit();
        }
    }, 50);
};

const copy = async () => {
    if (!shortUrl.value) {
        return;
    }
    await navigator.clipboard.writeText(shortUrl.value);
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 2000);
};
</script>

<template>
    <Head title="URLShortener — Shorten your links">
        <link rel="preconnect" href="https://rsms.me/" />
        <link rel="stylesheet" href="https://rsms.me/inter/inter.css" />
    </Head>

    <div class="flex min-h-screen flex-col bg-[#FDFDFC] text-[#1b1b18] dark:bg-[#0a0a0a] dark:text-[#EDEDEC]">
        <!-- Top navigation -->
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between px-6 py-6 lg:px-8">
            <div class="flex items-center gap-2 font-semibold">
                <span class="flex h-8 w-8 items-center justify-center rounded-md bg-[#f53003] text-white dark:bg-[#FF4433]">
                    <svg
                        class="h-5 w-5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" />
                        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />
                    </svg>
                </span>
                <span>URLShortener</span>
            </div>

            <nav class="flex items-center gap-3 text-sm">
                <template v-if="page.props.auth.user">
                    <Link
                        :href="route('dashboard')"
                        class="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                    >
                        Dashboard
                    </Link>
                    <Link
                        method="post"
                        :href="route('logout')"
                        as="button"
                        class="inline-block cursor-pointer rounded-sm border border-transparent px-5 py-1.5 leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                    >
                        Sign out
                    </Link>
                </template>
                <template v-else>
                    <Link
                        :href="route('login')"
                        class="inline-block rounded-sm border border-transparent px-5 py-1.5 leading-normal text-[#1b1b18] hover:border-[#19140035] dark:text-[#EDEDEC] dark:hover:border-[#3E3E3A]"
                    >
                        Log in
                    </Link>
                    <Link
                        :href="route('register')"
                        class="inline-block rounded-sm border border-[#19140035] px-5 py-1.5 leading-normal text-[#1b1b18] hover:border-[#1915014a] dark:border-[#3E3E3A] dark:text-[#EDEDEC] dark:hover:border-[#62605b]"
                    >
                        Register
                    </Link>
                </template>
            </nav>
        </header>

        <main class="flex flex-1 items-center justify-center px-6 py-16 lg:px-8">
            <!-- Authenticated users get the shorten form -->
            <div v-if="page.props.auth.user" class="mx-auto w-full max-w-xl">
                <h1 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Shorten a URL</h1>
                <p class="mt-3 text-center text-[#706f6c] dark:text-[#A1A09A]">Paste a long link and get a short, shareable one.</p>

                <!-- Success state -->
                <div v-if="shortUrl" class="mt-8 rounded-lg border border-green-600/30 bg-green-50 p-4 dark:border-green-500/30 dark:bg-green-950/30">
                    <p class="text-sm font-medium text-green-700 dark:text-green-400">Your short URL is ready!</p>
                    <div class="mt-2 flex items-center gap-2">
                        <input
                            :value="shortUrl"
                            readonly
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                        />
                        <button
                            type="button"
                            @click="copy"
                            class="shrink-0 cursor-pointer rounded-md border border-black bg-[#1b1b18] px-4 py-2 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                        >
                            {{ copied ? 'Copied!' : 'Copy' }}
                        </button>
                    </div>
                </div>

                <!-- Form -->
                <form @submit.prevent="submit" class="mt-8 flex flex-col gap-4">
                    <div>
                        <label for="original_url" class="mb-1 block text-sm font-medium">Long URL</label>
                        <input
                            id="original_url"
                            v-model="form.original_url"
                            type="url"
                            required
                            placeholder="https://example.com/very/long/link"
                            autocomplete="off"
                            @paste="onPaste"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm focus:border-[#1b1b18] focus:outline-none dark:border-[#3E3E3A] dark:bg-[#161615] dark:focus:border-[#EDEDEC]"
                        />
                        <p v-if="form.errors.original_url" class="mt-1 text-sm text-red-600 dark:text-red-400">
                            {{ form.errors.original_url }}
                        </p>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-[#706f6c] dark:text-[#A1A09A]">
                        <input v-model="autoSubmit" type="checkbox" class="rounded" />
                        Auto-submit when I paste a link
                    </label>

                    <!-- Advanced options toggle -->
                    <button
                        type="button"
                        @click="showAdvanced = !showAdvanced"
                        class="self-start text-sm font-medium text-[#f53003] hover:underline dark:text-[#FF4433]"
                    >
                        {{ showAdvanced ? '− Hide advanced options' : '+ Advanced options' }}
                    </button>

                    <div v-show="showAdvanced" class="flex flex-col gap-4 rounded-lg border border-[#19140020] p-4 dark:border-[#3E3E3A]">
                        <div>
                            <label for="custom_slug" class="mb-1 block text-sm font-medium">Custom slug</label>
                            <div class="relative">
                                <input
                                    id="custom_slug"
                                    v-model="form.custom_slug"
                                    type="text"
                                    placeholder="my-link"
                                    autocapitalize="off"
                                    autocomplete="off"
                                    spellcheck="false"
                                    class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 pr-10 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                                />
                                <!-- Availability indicator -->
                                <span class="absolute inset-y-0 right-3 flex items-center text-sm">
                                    <span v-if="slugStatus === 'checking'" class="text-[#706f6c] dark:text-[#A1A09A]">…</span>
                                    <span v-else-if="slugStatus === 'available'" class="font-bold text-green-600 dark:text-green-400">✓</span>
                                    <span
                                        v-else-if="slugStatus === 'taken' || slugStatus === 'reserved' || slugStatus === 'invalid'"
                                        class="font-bold text-red-600 dark:text-red-400"
                                        >✕</span
                                    >
                                </span>
                            </div>

                            <!-- Live preview of the resulting short URL -->
                            <p class="mt-1 text-xs text-[#706f6c] dark:text-[#A1A09A]">{{ slugPreview }}</p>

                            <!-- Live status / server error -->
                            <p v-if="form.errors.custom_slug" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                {{ form.errors.custom_slug }}
                            </p>
                            <p v-else-if="slugStatus === 'available'" class="mt-1 text-sm text-green-600 dark:text-green-400">
                                This slug is available.
                            </p>
                            <p v-else-if="slugStatus === 'taken'" class="mt-1 text-sm text-red-600 dark:text-red-400">This slug is already taken.</p>
                            <p v-else-if="slugStatus === 'reserved'" class="mt-1 text-sm text-red-600 dark:text-red-400">This slug is reserved.</p>
                            <p v-else-if="slugStatus === 'invalid'" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                3–20 chars: letters, numbers and hyphens, starting and ending with a letter or number.
                            </p>
                        </div>

                        <div>
                            <label for="title" class="mb-1 block text-sm font-medium">Title</label>
                            <input
                                id="title"
                                v-model="form.title"
                                type="text"
                                placeholder="Friendly name (optional)"
                                class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                            />
                            <p v-if="form.errors.title" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.title }}</p>
                        </div>

                        <div>
                            <label for="expires_at" class="mb-1 block text-sm font-medium">Expires at</label>
                            <div class="mb-2 flex flex-wrap gap-1">
                                <button
                                    v-for="preset in EXPIRY_PRESETS"
                                    :key="preset.key"
                                    type="button"
                                    class="rounded-full border border-[#19140035] px-3 py-0.5 text-xs hover:bg-black/5 dark:border-[#3E3E3A] dark:hover:bg-white/10"
                                    @click="setExpiry(preset.key)"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                            <input
                                id="expires_at"
                                v-model="form.expires_at"
                                type="datetime-local"
                                class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                            />
                            <p v-if="form.errors.expires_at" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                {{ form.errors.expires_at }}
                            </p>
                        </div>

                        <div>
                            <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                            <input
                                id="password"
                                v-model="form.password"
                                type="password"
                                placeholder="Protect this link (optional)"
                                autocomplete="new-password"
                                class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                            />
                            <p v-if="form.errors.password" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                {{ form.errors.password }}
                            </p>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="mt-2 inline-flex items-center justify-center rounded-md border border-black bg-[#1b1b18] px-6 py-2.5 text-sm font-medium text-white hover:bg-black disabled:opacity-60 dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                    >
                        {{ form.processing ? 'Shortening…' : 'Shorten URL' }}
                    </button>
                </form>
            </div>

            <!-- Guests get a simple shorten form + hero -->
            <div v-else class="mx-auto w-full max-w-xl text-center">
                <h1 class="text-4xl font-bold tracking-tight sm:text-5xl">
                    Shorten links.
                    <span class="text-[#f53003] dark:text-[#FF4433]">Track everything.</span>
                </h1>
                <p class="mx-auto mt-4 max-w-lg text-[#706f6c] dark:text-[#A1A09A]">Paste a long URL to get a short link — no account needed.</p>

                <!-- Success -->
                <div
                    v-if="shortUrl"
                    class="mt-8 rounded-lg border border-green-600/30 bg-green-50 p-4 text-left dark:border-green-500/30 dark:bg-green-950/30"
                >
                    <p class="text-sm font-medium text-green-700 dark:text-green-400">Your short URL is ready!</p>
                    <div class="mt-2 flex items-center gap-2">
                        <input
                            :value="shortUrl"
                            readonly
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                        />
                        <button
                            type="button"
                            class="shrink-0 cursor-pointer rounded-md border border-black bg-[#1b1b18] px-4 py-2 text-sm font-medium text-white dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]"
                            @click="copy"
                        >
                            {{ copied ? 'Copied!' : 'Copy' }}
                        </button>
                    </div>
                    <p class="mt-2 text-sm text-[#706f6c] dark:text-[#A1A09A]">
                        <Link :href="route('register')" class="font-medium text-[#f53003] hover:underline dark:text-[#FF4433]">Sign up</Link>
                        to get analytics, custom slugs, and more!
                    </p>
                </div>

                <!-- Simple form -->
                <form @submit.prevent="submit" class="mt-6 flex flex-col gap-3 text-left">
                    <div class="flex gap-2">
                        <input
                            id="original_url"
                            v-model="form.original_url"
                            type="url"
                            required
                            placeholder="https://example.com/very/long/link"
                            autocomplete="off"
                            @paste="onPaste"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                        />
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="shrink-0 rounded-md border border-black bg-[#1b1b18] px-5 py-2 text-sm font-medium text-white hover:bg-black disabled:opacity-60 dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]"
                        >
                            {{ form.processing ? 'Shortening…' : 'Shorten' }}
                        </button>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-[#706f6c] dark:text-[#A1A09A]">
                        <input v-model="autoSubmit" type="checkbox" class="rounded" />
                        Auto-submit when I paste a link
                    </label>
                    <p v-if="form.errors.original_url" class="text-sm text-red-600 dark:text-red-400">{{ form.errors.original_url }}</p>
                </form>

                <!-- Session-based recent links -->
                <div v-if="guestLinks.length" class="mt-8 text-left">
                    <h2 class="text-sm font-medium">Your recent links</h2>
                    <ul class="mt-2 flex flex-col gap-1 text-sm">
                        <li v-for="link in guestLinks" :key="link">
                            <a :href="link" target="_blank" rel="noopener noreferrer" class="text-[#f53003] hover:underline dark:text-[#FF4433]">{{
                                link
                            }}</a>
                        </li>
                    </ul>
                </div>
            </div>
        </main>

        <footer class="mx-auto w-full max-w-5xl px-6 py-8 text-center text-sm text-[#706f6c] dark:text-[#A1A09A] lg:px-8">
            Built with Laravel, Inertia, Vue &amp; Tailwind CSS.
        </footer>
    </div>
</template>
