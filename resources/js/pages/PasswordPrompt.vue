<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{ slug: string; title: string }>();

const form = useForm({ password: '' });
const show = ref(false);

const submit = () => {
    form.post(route('redirect.verify', props.slug), {
        onError: () => form.reset('password'),
    });
};
</script>

<template>
    <Head title="Protected link" />

    <div
        class="flex min-h-screen flex-col items-center justify-center bg-[#FDFDFC] px-6 text-center text-[#1b1b18] dark:bg-[#0a0a0a] dark:text-[#EDEDEC]"
    >
        <div class="w-full max-w-sm">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <p class="mt-2 text-sm text-[#706f6c] dark:text-[#A1A09A]">This link is password-protected. Enter the password to continue.</p>

            <form class="mt-6 flex flex-col gap-3 text-left" @submit.prevent="submit">
                <div>
                    <div class="relative">
                        <input
                            :type="show ? 'text' : 'password'"
                            v-model="form.password"
                            required
                            autofocus
                            placeholder="Password"
                            class="w-full rounded-md border border-[#19140035] bg-white px-3 py-2 pr-16 text-sm dark:border-[#3E3E3A] dark:bg-[#161615]"
                        />
                        <button
                            type="button"
                            class="absolute inset-y-0 right-3 text-xs text-[#706f6c] hover:underline dark:text-[#A1A09A]"
                            @click="show = !show"
                        >
                            {{ show ? 'Hide' : 'Show' }}
                        </button>
                    </div>
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.password }}</p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-md border border-black bg-[#1b1b18] px-6 py-2.5 text-sm font-medium text-white hover:bg-black disabled:opacity-60 dark:border-[#eeeeec] dark:bg-[#eeeeec] dark:text-[#1C1C1A] dark:hover:bg-white"
                >
                    {{ form.processing ? 'Checking…' : 'Continue' }}
                </button>
            </form>
        </div>
    </div>
</template>
