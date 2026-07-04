<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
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
                <template v-if="$page.props.auth.user">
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

        <!-- Hero -->
        <main class="flex flex-1 items-center justify-center px-6 py-16 lg:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <span
                    class="inline-flex items-center rounded-full border border-[#19140020] px-3 py-1 text-xs font-medium text-[#706f6c] dark:border-[#3E3E3A] dark:text-[#A1A09A]"
                >
                    Fast, private, and reliable
                </span>

                <h1 class="mt-6 text-4xl font-bold tracking-tight sm:text-6xl">
                    Shorten links.
                    <span class="text-[#f53003] dark:text-[#FF4433]">Track everything.</span>
                </h1>

                <p class="mx-auto mt-6 max-w-xl text-lg text-[#706f6c] dark:text-[#A1A09A]">
                    Turn long, unwieldy URLs into short, memorable links — complete with click analytics, custom slugs, QR codes, and more.
                    Placeholder hero for the URLShortener project.
                </p>

                <div class="mt-10 flex items-center justify-center gap-4">
                    <Link
                        :href="$page.props.auth.user ? route('dashboard') : route('register')"
                        class="inline-block rounded-md border border-black bg-[#1b1b18] px-6 py-2.5 text-sm font-medium text-white hover:bg-black dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                    >
                        Get started
                    </Link>
                    <a
                        href="https://laravel.com/docs"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-block rounded-md border border-[#19140035] px-6 py-2.5 text-sm font-medium hover:border-[#1915014a] dark:border-[#3E3E3A] dark:hover:border-[#62605b]"
                    >
                        Learn more
                    </a>
                </div>
            </div>
        </main>

        <footer class="mx-auto w-full max-w-5xl px-6 py-8 text-center text-sm text-[#706f6c] dark:text-[#A1A09A] lg:px-8">
            Built with Laravel, Inertia, Vue &amp; Tailwind CSS.
        </footer>
    </div>
</template>
