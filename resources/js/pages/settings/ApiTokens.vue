<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { BreadcrumbItem, SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Token {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string;
}

defineProps<{ tokens: Token[]; max: number }>();

const page = usePage<SharedData>();
const newToken = computed(() => page.props.flash?.token ?? null);

const breadcrumbItems: BreadcrumbItem[] = [{ title: 'API tokens', href: '/settings/tokens' }];

const form = useForm({ name: '' });

const create = () => form.post(route('api-tokens.store'), { preserveScroll: true, onSuccess: () => form.reset() });

const revoke = (id: number) => {
    if (window.confirm('Revoke this token? Any app using it will stop working.')) {
        router.delete(route('api-tokens.destroy', id), { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="API tokens" />

    <AppLayout :breadcrumbs="breadcrumbItems">
        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall title="API tokens" description="Create tokens to use the URL-shortener REST API." />

                <!-- One-time token display -->
                <div v-if="newToken" class="rounded-lg border border-green-600/30 bg-green-50 p-4 dark:border-green-500/30 dark:bg-green-950/30">
                    <p class="text-sm font-medium text-green-700 dark:text-green-400">Copy your new token now — it won't be shown again.</p>
                    <code class="mt-2 block break-all rounded bg-white px-3 py-2 text-xs dark:bg-[#161615]">{{ newToken }}</code>
                </div>

                <!-- Create form -->
                <form class="flex items-end gap-2" @submit.prevent="create">
                    <div class="flex-1">
                        <label class="mb-1 block text-sm font-medium">Token name</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="e.g. My CLI tool"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-md border border-black bg-[#1b1b18] px-4 py-2 text-sm font-medium text-white hover:bg-black disabled:opacity-60 dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A]"
                    >
                        Create
                    </button>
                </form>

                <!-- Token list -->
                <div class="rounded-lg border border-sidebar-border/70 dark:border-sidebar-border">
                    <div v-if="tokens.length === 0" class="p-4 text-sm text-[#706f6c] dark:text-[#A1A09A]">No tokens yet.</div>
                    <div
                        v-for="token in tokens"
                        :key="token.id"
                        class="flex items-center justify-between border-b border-[#19140012] p-3 last:border-0 dark:border-[#3E3E3A]"
                    >
                        <div>
                            <p class="text-sm font-medium">{{ token.name }}</p>
                            <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">
                                Created {{ token.created_at }} · Last used {{ token.last_used_at ?? 'never' }}
                            </p>
                        </div>
                        <button type="button" class="text-sm text-red-600 hover:underline dark:text-red-400" @click="revoke(token.id)">Revoke</button>
                    </div>
                </div>
                <p class="text-xs text-[#706f6c] dark:text-[#A1A09A]">Up to {{ max }} active tokens.</p>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
