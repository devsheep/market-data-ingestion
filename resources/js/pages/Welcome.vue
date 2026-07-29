<script setup lang="ts">
import { onMounted, ref } from 'vue';

interface Instrument {
    id: number;
    symbol: string;
    name: string;
    currency: string;
}

interface InstrumentPage {
    data: Instrument[];
}

const instruments = ref<Instrument[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);

onMounted(async () => {
    try {
        const response = await fetch('/api/instruments');

        if (!response.ok) {
            throw new Error(
                `API request failed with status ${response.status}`,
            );
        }

        const page = (await response.json()) as InstrumentPage;
        instruments.value = page.data;
    } catch (reason: unknown) {
        error.value =
            reason instanceof Error ? reason.message : 'Unexpected error';
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <main>
        <h1>Instruments</h1>

        <p v-if="loading">Loading...</p>
        <p v-else-if="error">Error: {{ error }}</p>

        <ul v-else>
            <li v-for="instrument in instruments" :key="instrument.id">
                {{ instrument.symbol }} — {{ instrument.name }} ({{
                    instrument.currency
                }})
            </li>
        </ul>
    </main>
</template>
