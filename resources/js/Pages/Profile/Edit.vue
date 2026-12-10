<script setup>
import FormPageHeader from '@/Components/FormPageHeader.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { useTenant } from '@/composables/useTenant';
import { profileLayoutKind } from '@/utils/profileLayout';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

// No /passeg o perfil usa a moldura do inquilino (sidebar, módulos e marca); na Talents, o layout de sempre.
const layouts = { admin: AdminLayout, client: ClientLayout, authenticated: AuthenticatedLayout };
const page = usePage();
const { isDefaultTenant } = useTenant();
const layout = computed(
    () => layouts[profileLayoutKind({ isDefaultTenant: isDefaultTenant.value, role: page.props.auth?.user?.role })],
);
</script>

<template>
    <Head title="Perfil" />

    <component :is="layout">
        <template #header>
            <FormPageHeader :back-href="route('dashboard')" title="Perfil" />
        </template>

        <div class="w-full space-y-6">
            <div class="surface-card p-4 sm:p-8">
                <UpdateProfileInformationForm
                    :must-verify-email="mustVerifyEmail"
                    :status="status"
                    class="max-w-xl"
                />
            </div>

            <div class="surface-card p-4 sm:p-8">
                <UpdatePasswordForm class="max-w-xl" />
            </div>

            <div class="surface-card p-4 sm:p-8">
                <DeleteUserForm class="max-w-xl" />
            </div>
        </div>
    </component>
</template>
