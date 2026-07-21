<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';

defineProps<{
    stats: {
        users: number;
        links: number;
        clicks: number;
    };
    users: {
        id: number;
        name: string;
        email: string;
        roles: string[];
        created_at: string;
    }[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Admin', href: '/admin' }];
</script>

<template>
    <Head title="Admin" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-sidebar-border/70 p-4">
                    <div class="text-sm text-muted-foreground">Users</div>
                    <div class="text-2xl font-semibold">{{ stats.users }}</div>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4">
                    <div class="text-sm text-muted-foreground">Links</div>
                    <div class="text-2xl font-semibold">{{ stats.links }}</div>
                </div>
                <div class="rounded-xl border border-sidebar-border/70 p-4">
                    <div class="text-sm text-muted-foreground">Clicks</div>
                    <div class="text-2xl font-semibold">{{ stats.clicks }}</div>
                </div>
            </div>

            <div class="rounded-xl border border-sidebar-border/70 p-4">
                <h2 class="mb-3 text-lg font-semibold">Recent users</h2>
                <table class="w-full text-left text-sm">
                    <thead class="text-muted-foreground">
                        <tr>
                            <th class="py-2">Name</th>
                            <th class="py-2">Email</th>
                            <th class="py-2">Roles</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users" :key="user.id" class="border-t border-sidebar-border/40">
                            <td class="py-2">{{ user.name }}</td>
                            <td class="py-2">{{ user.email }}</td>
                            <td class="py-2">{{ user.roles.join(', ') || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
