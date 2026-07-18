<script setup lang="ts">
import { TransitionRoot } from '@headlessui/vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import DeleteUser from '@/components/DeleteUser.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInitials } from '@/composables/useInitials';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';

interface Props {
    mustVerifyEmail: boolean;
    status?: string;
    className?: string;
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profile settings',
        href: '/settings/profile',
    },
];

const page = usePage<SharedData>();
const user = page.props.auth.user as User;

// Reactive view of the authenticated user so avatar changes reflect
// immediately after an upload/remove (page.props updates in place, but the
// `user` snapshot above does not).
const authUser = computed(() => page.props.auth.user as User);

const form = useForm({
    name: user.name,
    email: user.email,
});

const submit = () => {
    form.patch(route('profile.update'), {
        preserveScroll: true,
    });
};

const { getInitials } = useInitials();

// Avatar upload handling
const avatarInput = ref<HTMLInputElement | null>(null);
const avatarPreview = ref<string | null>(null);

const avatarForm = useForm<{ avatar: File | null }>({
    avatar: null,
});

// Show the locally selected preview if present, otherwise the stored avatar.
const currentAvatar = computed(() => avatarPreview.value ?? (authUser.value.avatar && authUser.value.avatar !== '' ? authUser.value.avatar : null));

const selectAvatar = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    avatarForm.avatar = file;
    avatarPreview.value = file ? URL.createObjectURL(file) : null;
};

const uploadAvatar = () => {
    avatarForm.post(route('profile.avatar.store'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            avatarForm.reset();
            avatarPreview.value = null;
            if (avatarInput.value) {
                avatarInput.value.value = '';
            }
        },
    });
};

const removeAvatar = () => {
    avatarForm.delete(route('profile.avatar.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            avatarForm.reset();
            avatarPreview.value = null;
            if (avatarInput.value) {
                avatarInput.value.value = '';
            }
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Profile settings" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall title="Profile picture" description="Upload a photo to personalize your account" />

                <div class="flex items-center gap-6">
                    <Avatar class="h-20 w-20 overflow-hidden rounded-full">
                        <AvatarImage v-if="currentAvatar" :src="currentAvatar" :alt="user.name" />
                        <AvatarFallback class="rounded-full text-xl text-black dark:text-white">
                            {{ getInitials(user.name) }}
                        </AvatarFallback>
                    </Avatar>

                    <div class="flex flex-col gap-2">
                        <input
                            ref="avatarInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="hidden"
                            @change="selectAvatar"
                        />

                        <div class="flex flex-wrap items-center gap-3">
                            <Button type="button" variant="outline" @click="avatarInput?.click()">Choose image</Button>

                            <Button v-if="avatarForm.avatar" type="button" :disabled="avatarForm.processing" @click="uploadAvatar">
                                Upload
                            </Button>

                            <Button
                                v-else-if="authUser.avatar"
                                type="button"
                                variant="destructive"
                                :disabled="avatarForm.processing"
                                @click="removeAvatar"
                            >
                                Remove
                            </Button>
                        </div>

                        <p class="text-xs text-muted-foreground">JPG, PNG or WEBP — large images are resized automatically.</p>
                        <InputError :message="avatarForm.errors.avatar" />
                    </div>
                </div>

                <HeadingSmall title="Profile information" description="Update your name and email address" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="name">Name</Label>
                        <Input id="name" class="mt-1 block w-full" v-model="form.name" required autocomplete="name" placeholder="Full name" />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Email address</Label>
                        <Input
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            v-model="form.email"
                            required
                            autocomplete="username"
                            placeholder="Email address"
                        />
                        <InputError class="mt-2" :message="form.errors.email" />
                    </div>

                    <div v-if="mustVerifyEmail && !user.email_verified_at">
                        <p class="mt-2 text-sm text-neutral-800">
                            Your email address is unverified.
                            <Link
                                :href="route('verification.send')"
                                method="post"
                                as="button"
                                class="focus:outline-hidden rounded-md text-sm text-neutral-600 underline hover:text-neutral-900 focus:ring-2 focus:ring-offset-2"
                            >
                                Click here to re-send the verification email.
                            </Link>
                        </p>

                        <div v-if="status === 'verification-link-sent'" class="mt-2 text-sm font-medium text-green-600">
                            A new verification link has been sent to your email address.
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button :disabled="form.processing">Save</Button>

                        <TransitionRoot
                            :show="form.recentlySuccessful"
                            enter="transition ease-in-out"
                            enter-from="opacity-0"
                            leave="transition ease-in-out"
                            leave-to="opacity-0"
                        >
                            <p class="text-sm text-neutral-600">Saved.</p>
                        </TransitionRoot>
                    </div>
                </form>
            </div>

            <DeleteUser />
        </SettingsLayout>
    </AppLayout>
</template>
