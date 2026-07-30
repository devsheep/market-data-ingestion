<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import { errorMessage, responseError } from '@/lib/api';
import type {
    Instrument,
    Resolution,
    Statistic,
    StatisticsResponse,
} from '@/types';

const props = defineProps<{
    instruments: Instrument[];
    refreshKey: number;
}>();

const selectedInstrumentId = ref<number | null>(null);
const from = ref('2026-07-01');
const to = ref('2026-09-30');
const resolution = ref<Resolution>('day');
const statistics = ref<Statistic[]>([]);
const analyticsLoading = ref(false);
const analyticsError = ref<string | null>(null);
const analyticsInstrument = ref<string | null>(null);

const selectedInstrument = computed(
    () =>
        props.instruments.find(
            (instrument) => instrument.id === selectedInstrumentId.value,
        ) ?? null,
);

const analyticsTotals = computed(() =>
    statistics.value.reduce(
        (totals, row) => ({
            trades: totals.trades + row.trades,
            volume: totals.volume + row.volume,
        }),
        { trades: 0, volume: 0 },
    ),
);

async function loadAnalytics(): Promise<void> {
    if (selectedInstrumentId.value === null) {
        return;
    }

    analyticsLoading.value = true;
    analyticsError.value = null;

    const query = new URLSearchParams({ group_by: resolution.value });

    if (from.value) {
        query.set('from', from.value);
    }

    if (to.value) {
        query.set('to', to.value);
    }

    try {
        const response = await fetch(
            `/api/instruments/${selectedInstrumentId.value}/stats?${query.toString()}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(await responseError(response));
        }

        const payload = (await response.json()) as StatisticsResponse;
        analyticsInstrument.value = payload.instrument;
        statistics.value = payload.statistics;
    } catch (reason: unknown) {
        statistics.value = [];
        analyticsError.value = errorMessage(reason);
    } finally {
        analyticsLoading.value = false;
    }
}

function formatNumber(value: number | null): string {
    if (value === null) {
        return '—';
    }

    return new Intl.NumberFormat('it-IT', {
        maximumFractionDigits: 2,
    }).format(value);
}

function formatPeriod(value: string): string {
    const normalizedValue = value.replace(
        /(\.\d{3})\d+(?=Z$|[+-]\d{2}:\d{2}$)/,
        '$1',
    );
    const period = new Date(normalizedValue);

    if (Number.isNaN(period.getTime())) {
        return value || '—';
    }

    return new Intl.DateTimeFormat('it-IT', {
        dateStyle: 'medium',
        timeStyle: resolution.value === 'hour' ? 'short' : undefined,
        timeZone: 'UTC',
    }).format(period);
}

watch(
    () => props.instruments,
    (instruments) => {
        const selectionIsAvailable = instruments.some(
            (instrument) => instrument.id === selectedInstrumentId.value,
        );

        if (selectionIsAvailable) {
            return;
        }

        selectedInstrumentId.value = instruments[0]?.id ?? null;

        if (selectedInstrumentId.value !== null) {
            void loadAnalytics();
        }
    },
    { immediate: true },
);

watch(
    () => props.refreshKey,
    () => {
        void loadAnalytics();
    },
);
</script>

<template>
    <section class="panel" aria-labelledby="analytics-title">
        <div class="section-heading">
            <div>
                <p class="step">02</p>
                <h2 id="analytics-title">Analytics</h2>
            </div>
            <span v-if="selectedInstrument" class="instrument-badge">
                {{ selectedInstrument.symbol }} ·
                {{ selectedInstrument.currency }}
            </span>
        </div>

        <form class="filters" @submit.prevent="loadAnalytics">
            <label>
                Strumento
                <select v-model.number="selectedInstrumentId">
                    <option
                        v-for="instrument in instruments"
                        :key="instrument.id"
                        :value="instrument.id"
                    >
                        #{{ instrument.id }} — {{ instrument.symbol }}
                    </option>
                </select>
            </label>
            <label>
                Da
                <input v-model="from" type="date" />
            </label>
            <label>
                A
                <input v-model="to" type="date" />
            </label>
            <label>
                Raggruppamento
                <select v-model="resolution">
                    <option value="hour">Orario</option>
                    <option value="day">Giornaliero</option>
                    <option value="month">Mensile</option>
                </select>
            </label>
            <button
                class="secondary-button"
                :disabled="analyticsLoading || selectedInstrumentId === null"
                type="submit"
            >
                {{ analyticsLoading ? 'Caricamento…' : 'Aggiorna' }}
            </button>
        </form>

        <p v-if="analyticsError" class="message error-message">
            {{ analyticsError }}
        </p>

        <template v-else>
            <div class="summary-grid">
                <article>
                    <span>Strumento</span>
                    <strong>{{ analyticsInstrument ?? '—' }}</strong>
                </article>
                <article>
                    <span>Bucket</span>
                    <strong>{{ statistics.length }}</strong>
                </article>
                <article>
                    <span>Trade</span>
                    <strong>{{ formatNumber(analyticsTotals.trades) }}</strong>
                </article>
                <article>
                    <span>Volume</span>
                    <strong>{{ formatNumber(analyticsTotals.volume) }}</strong>
                </article>
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Periodo</th>
                            <th>Trade</th>
                            <th>Volume</th>
                            <th>Min</th>
                            <th>Max</th>
                            <th>VWAP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="analyticsLoading">
                            <td colspan="6">Caricamento analytics…</td>
                        </tr>
                        <tr v-else-if="statistics.length === 0">
                            <td colspan="6">
                                Nessun dato nel range selezionato.
                            </td>
                        </tr>
                        <tr
                            v-for="row in statistics"
                            v-else
                            :key="`${row.period}-${resolution}`"
                        >
                            <td>{{ formatPeriod(row.period) }}</td>
                            <td>{{ formatNumber(row.trades) }}</td>
                            <td>{{ formatNumber(row.volume) }}</td>
                            <td>{{ formatNumber(row.min_price) }}</td>
                            <td>{{ formatNumber(row.max_price) }}</td>
                            <td>{{ formatNumber(row.vwap) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</template>
