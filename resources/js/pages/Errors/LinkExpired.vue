<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ expiredAt?: string }>();
</script>

<template>
    <Head title="Link expired" />
    <div
        class="flex min-h-screen flex-col items-center justify-center bg-[#FDFDFC] px-6 text-center text-[#1b1b18] dark:bg-[#0a0a0a] dark:text-[#EDEDEC]"
    >
        <p class="text-5xl font-bold text-[#f53003] dark:text-[#FF4433]">410</p>
        <h1 class="mt-4 text-2xl font-semibold">This link has expired</h1>
        <p class="mt-2 max-w-md text-[#706f6c] dark:text-[#A1A09A]">
            <template v-if="expiredAt">This link expired {{ expiredAt }} and is no longer available.</template>
            <template v-else>This link has expired and is no longer available.</template>
        </p>
        <Link
            :href="route('home')"
            class="mt-8 inline-block rounded-md border border-black bg-[#1b1b18] px-6 py-2.5 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
        >
            Go home
        </Link>
    </div>
</template>
