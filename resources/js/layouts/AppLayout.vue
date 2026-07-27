<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';
import { Link } from '@inertiajs/vue3';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- Top navigation bar -->
        <nav class="flex items-center justify-between gap-4 border-b border-sidebar-border/70 px-4 py-3 dark:border-sidebar-border">
            <Link :href="route('home')" class="font-semibold text-[#1b1b18] dark:text-[#EDEDEC]"> URLShortener </Link>

            <div class="flex items-center gap-4 text-sm">
                <template v-if="$page.props.auth.user">
                    <span class="text-[#706f6c] dark:text-[#A1A09A]">{{ $page.props.auth.user.name }}</span>
                    <Link :href="route('dashboard')" class="text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"> My Links </Link>
                    <Link :href="route('analytics')" class="text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"> Analytics </Link>
                    <!-- `can?.` is load-bearing: any response whose auth payload omits `can` must not blank the layout. -->
                    <Link
                        v-if="$page.props.auth.can?.accessAdmin === true"
                        :href="route('admin.logs.index')"
                        class="text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"
                    >
                        Logs
                    </Link>
                    <Link method="post" :href="route('logout')" as="button" class="cursor-pointer text-[#1b1b18] hover:underline dark:text-[#EDEDEC]">
                        Log out
                    </Link>
                </template>
                <template v-else>
                    <Link :href="route('login')" class="text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"> Log in </Link>
                    <Link :href="route('register')" class="text-[#1b1b18] hover:underline dark:text-[#EDEDEC]"> Register </Link>
                </template>
            </div>
        </nav>

        <slot />
    </AppLayout>
</template>
