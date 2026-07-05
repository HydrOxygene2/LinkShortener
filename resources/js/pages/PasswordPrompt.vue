<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

// Minimal placeholder for the password-protected branch of the redirect handler.
// The full prompt + verification flow (form, session, rate limiting) is built in
// issue #11; this only proves the redirect handler routes here correctly.
defineProps<{ slug: string; title: string }>();
</script>

<template>
    <Head title="Protected link" />
    <div
        class="flex min-h-screen flex-col items-center justify-center bg-[#FDFDFC] px-6 text-center text-[#1b1b18] dark:bg-[#0a0a0a] dark:text-[#EDEDEC]"
    >
        <h1 class="text-2xl font-semibold">{{ title }}</h1>
        <p class="mt-2 max-w-md text-[#706f6c] dark:text-[#A1A09A]">This link is password-protected. Enter the password to continue.</p>
        <p class="mt-6 text-sm text-[#706f6c] dark:text-[#A1A09A]">(Password entry is added in issue&nbsp;#11.)</p>
    </div>
</template>
