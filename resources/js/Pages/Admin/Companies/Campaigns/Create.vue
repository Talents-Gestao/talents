<script setup>
import FormPageHeader from '@/Components/FormPageHeader.vue';
import CampaignForm from '@/Components/Nr1Campaign/CampaignForm.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    company: { type: Object, required: true },
    templates: { type: Array, required: true },
    defaultTemplateId: { type: Number, default: null },
});
</script>

<template>
    <Head :title="`Nova campanha · ${company.name}`" />

    <AdminLayout>
        <template #header>
            <FormPageHeader :back-href="route('nr1.empresas')" back-label="Escolha a empresa" :title="`Nova campanha · ${company.name}`" />
        </template>

        <CampaignForm :templates="templates" :default-template-id="defaultTemplateId" :submit-url="route('admin.companies.campaigns.store', company.id)" />
    </AdminLayout>
</template>
