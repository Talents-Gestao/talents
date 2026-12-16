<script setup>
import FormPageHeader from '@/Components/FormPageHeader.vue';
import CampaignForm from '@/Components/Nr1Campaign/CampaignForm.vue';
import ClientLayout from '@/Layouts/ClientLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    templates: { type: Array, required: true },
    defaultTemplateId: { type: Number, default: null },
    hasDepartments: { type: Boolean, default: true },
    departmentsUrl: { type: String, default: null },
});
</script>

<template>
    <Head title="Nova campanha" />

    <ClientLayout>
        <template #header>
            <FormPageHeader :back-href="route('client.surveys.index')" back-label="Campanhas" title="Nova campanha" />
        </template>

        <CampaignForm :templates="templates" :default-template-id="defaultTemplateId" :has-departments="hasDepartments" :departments-url="departmentsUrl" :submit-url="route('client.surveys.store')" />
    </ClientLayout>
</template>
