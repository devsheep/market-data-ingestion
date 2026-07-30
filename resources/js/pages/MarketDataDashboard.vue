<script setup lang="ts">
import { onMounted, ref } from 'vue';

import AnalyticsPanel from '@/components/AnalyticsPanel.vue';
import TradeImportPanel from '@/components/TradeImportPanel.vue';
import { errorMessage, responseError } from '@/lib/api';
import type { Instrument, InstrumentPage } from '@/types';

const instruments = ref<Instrument[]>([]);
const instrumentsLoading = ref(true);
const instrumentsError = ref<string | null>(null);
const analyticsRefreshKey = ref(0);

async function loadInstruments(): Promise<void> {
    instrumentsLoading.value = true;
    instrumentsError.value = null;

    try {
        const response = await fetch(
            '/api/instruments?per_page=100&order_by=symbol&direction=asc',
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(await responseError(response));
        }

        const page = (await response.json()) as InstrumentPage;
        instruments.value = page.data;
    } catch (reason: unknown) {
        instrumentsError.value = errorMessage(reason);
    } finally {
        instrumentsLoading.value = false;
    }
}

function refreshAnalytics(): void {
    analyticsRefreshKey.value++;
}

onMounted(loadInstruments);
</script>

<template>
    <main class="page-shell">
        <header class="page-header">
            <div>
                <h1>Market data ingestion</h1>
                <p class="intro">
                    Carica un CSV, osserva l'elaborazione asincrona e consulta
                    gli analytics materializzati.
                </p>
            </div>
        </header>

        <TradeImportPanel
            :instruments="instruments"
            :instruments-loading="instrumentsLoading"
            :instruments-error="instrumentsError"
            @completed="refreshAnalytics"
        />

        <AnalyticsPanel
            :instruments="instruments"
            :refresh-key="analyticsRefreshKey"
        />
    </main>
</template>

<style src="../../css/pages/market-data-dashboard.css"></style>
