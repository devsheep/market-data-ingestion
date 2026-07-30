<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type ImportState =
    'pending' | 'processing' | 'completed' | 'completed_with_errors' | 'failed';
type Resolution = 'hour' | 'day' | 'month';

interface Instrument {
    id: number;
    symbol: string;
    name: string;
    currency: string;
}

interface InstrumentPage {
    data: Instrument[];
}

interface ImportStarted {
    id: number;
    status: ImportState;
    message: string;
}

interface ImportErrorPreview {
    row_number: number;
    errors: string[];
    raw_data: Array<string | null> | null;
}

interface ImportErrorRow extends ImportErrorPreview {
    id: number;
    created_at: string | null;
}

interface ImportStatus {
    id: number;
    status: ImportState;
    total_rows: number;
    processed_rows: number;
    failed_rows: number;
    handled_rows: number;
    progress: number | null;
    is_terminal: boolean;
    completed_chunks: number;
    errors: ImportErrorPreview[];
    errors_truncated: boolean;
}

interface ImportErrorsMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface ImportErrorsResponse {
    data: ImportErrorRow[];
    meta: ImportErrorsMeta;
}

interface Statistic {
    period: string;
    trades: number;
    volume: number;
    min_price: number;
    max_price: number;
    vwap: number | null;
}

interface StatisticsResponse {
    id: number;
    instrument: string;
    statistics: Statistic[];
}

interface ApiErrorResponse {
    message?: string;
    errors?: Record<string, string[]>;
}

const instruments = ref<Instrument[]>([]);
const instrumentsLoading = ref(true);
const instrumentsError = ref<string | null>(null);

const selectedFile = ref<File | null>(null);
const uploadSubmitting = ref(false);
const uploadError = ref<string | null>(null);
const pollingError = ref<string | null>(null);
const importStatus = ref<ImportStatus | null>(null);
const activeImportId = ref<number | null>(null);
const importErrors = ref<ImportErrorRow[]>([]);
const importErrorsMeta = ref<ImportErrorsMeta>(emptyImportErrorsMeta());
const importErrorsLoading = ref(false);
const importErrorsError = ref<string | null>(null);
let pollingTimer: ReturnType<typeof setTimeout> | null = null;
let importErrorsRequest = 0;

const selectedInstrumentId = ref<number | null>(null);
const from = ref('2026-07-01');
const to = ref('2026-09-30');
const resolution = ref<Resolution>('day');
const statistics = ref<Statistic[]>([]);
const analyticsLoading = ref(false);
const analyticsError = ref<string | null>(null);
const analyticsInstrument = ref<string | null>(null);

const importBusy = computed(
    () => uploadSubmitting.value || activeImportId.value !== null,
);

const progressLabel = computed(() => {
    if (!importStatus.value) {
        return '';
    }

    if (importStatus.value.progress === null) {
        return 'Scansione del file in corso';
    }

    return `${Math.round(importStatus.value.progress)}%`;
});

const statusLabel = computed(() => {
    const labels: Record<ImportState, string> = {
        pending: 'In attesa',
        processing: 'In elaborazione',
        completed: 'Completato',
        completed_with_errors: 'Completato con scarti',
        failed: 'Fallito',
    };

    return importStatus.value ? labels[importStatus.value.status] : '';
});

const selectedInstrument = computed(
    () =>
        instruments.value.find(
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

function onFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    selectedFile.value = input.files?.[0] ?? null;
    uploadError.value = null;
}

async function uploadTrades(): Promise<void> {
    if (!selectedFile.value || importBusy.value) {
        return;
    }

    clearPolling();
    uploadSubmitting.value = true;
    uploadError.value = null;
    pollingError.value = null;
    importStatus.value = null;
    resetImportErrors();

    const body = new FormData();
    body.append('file', selectedFile.value);

    try {
        const response = await fetch('/api/trades/import', {
            method: 'POST',
            body,
        });

        if (!response.ok) {
            throw new Error(await responseError(response));
        }

        const started = (await response.json()) as ImportStarted;
        activeImportId.value = started.id;
        await pollImport(started.id);
    } catch (reason: unknown) {
        uploadError.value = errorMessage(reason);
    } finally {
        uploadSubmitting.value = false;
    }
}

async function pollImport(importId: number): Promise<void> {
    if (activeImportId.value !== importId) {
        return;
    }

    try {
        const response = await fetch(`/api/trade-imports/${importId}`, {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error(await responseError(response));
        }

        const status = (await response.json()) as ImportStatus;
        importStatus.value = status;
        pollingError.value = null;

        if (status.failed_rows !== importErrorsMeta.value.total) {
            await loadImportErrors(
                importId,
                importErrorsMeta.value.current_page,
            );
        }

        if (status.is_terminal) {
            activeImportId.value = null;

            if (
                status.status === 'completed' ||
                status.status === 'completed_with_errors'
            ) {
                await loadAnalytics();
            }

            return;
        }
    } catch (reason: unknown) {
        pollingError.value = errorMessage(reason);
    }

    pollingTimer = setTimeout(() => {
        void pollImport(importId);
    }, 1000);
}

async function loadImportErrors(importId: number, page: number): Promise<void> {
    const request = ++importErrorsRequest;
    importErrorsLoading.value = true;
    importErrorsError.value = null;

    const query = new URLSearchParams({
        page: String(page),
        per_page: String(importErrorsMeta.value.per_page),
    });

    try {
        const response = await fetch(
            `/api/trade-imports/${importId}/errors?${query.toString()}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(await responseError(response));
        }

        const payload = (await response.json()) as ImportErrorsResponse;

        if (request !== importErrorsRequest) {
            return;
        }

        importErrors.value = payload.data;
        importErrorsMeta.value = payload.meta;
    } catch (reason: unknown) {
        if (request === importErrorsRequest) {
            importErrorsError.value = errorMessage(reason);
        }
    } finally {
        if (request === importErrorsRequest) {
            importErrorsLoading.value = false;
        }
    }
}

function changeImportErrorsPage(page: number): void {
    if (
        importStatus.value === null ||
        importErrorsLoading.value ||
        page < 1 ||
        page > importErrorsMeta.value.last_page
    ) {
        return;
    }

    void loadImportErrors(importStatus.value.id, page);
}

function emptyImportErrorsMeta(): ImportErrorsMeta {
    return {
        current_page: 1,
        last_page: 1,
        per_page: 20,
        total: 0,
        from: null,
        to: null,
    };
}

function resetImportErrors(): void {
    importErrorsRequest++;
    importErrors.value = [];
    importErrorsMeta.value = emptyImportErrorsMeta();
    importErrorsLoading.value = false;
    importErrorsError.value = null;
}

function clearPolling(): void {
    activeImportId.value = null;

    if (pollingTimer !== null) {
        clearTimeout(pollingTimer);
        pollingTimer = null;
    }
}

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

        if (selectedInstrumentId.value === null && page.data.length > 0) {
            selectedInstrumentId.value = page.data[0].id;
        }
    } catch (reason: unknown) {
        instrumentsError.value = errorMessage(reason);
    } finally {
        instrumentsLoading.value = false;
    }
}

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

async function responseError(response: Response): Promise<string> {
    const payload = (await response
        .json()
        .catch(() => null)) as ApiErrorResponse | null;

    if (payload?.errors) {
        return Object.values(payload.errors).flat().join(' ');
    }

    return payload?.message ?? `Richiesta fallita con stato ${response.status}`;
}

function errorMessage(reason: unknown): string {
    return reason instanceof Error ? reason.message : 'Errore inatteso';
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

onMounted(async () => {
    await loadInstruments();
    await loadAnalytics();
});

onBeforeUnmount(clearPolling);
</script>

<template>
    <main class="page-shell">
        <header class="page-header">
            <div>
                <p class="eyebrow">Market data ingestion</p>
                <h1>Trade import lab</h1>
                <p class="intro">
                    Carica un CSV, osserva l'elaborazione asincrona e consulta
                    gli analytics materializzati.
                </p>
            </div>
            <span class="environment-badge">Laravel · Redis · MySQL</span>
        </header>

        <section class="panel" aria-labelledby="import-title">
            <div class="section-heading">
                <div>
                    <p class="step">01</p>
                    <h2 id="import-title">Importa i trade</h2>
                </div>
                <a class="text-link" href="/api/trades/demo-csv" download>
                    Scarica CSV demo
                </a>
            </div>

            <div class="import-grid">
                <form class="upload-box" @submit.prevent="uploadTrades">
                    <label for="trade-file">File CSV</label>
                    <input
                        id="trade-file"
                        accept=".csv,text/csv,text/plain"
                        type="file"
                        @change="onFileSelected"
                    />
                    <p class="help-text">
                        Header richiesto:
                        <code>instrument_id,price,quantity,executed_at</code>
                    </p>
                    <button
                        class="primary-button"
                        :disabled="!selectedFile || importBusy"
                        type="submit"
                    >
                        {{
                            uploadSubmitting
                                ? 'Invio in corso…'
                                : importBusy
                                  ? 'Import in corso…'
                                  : 'Avvia import'
                        }}
                    </button>
                    <p v-if="uploadError" class="message error-message">
                        {{ uploadError }}
                    </p>
                </form>

                <div class="instrument-box">
                    <h3>Instrument ID disponibili</h3>
                    <p v-if="instrumentsLoading" class="muted">
                        Caricamento strumenti…
                    </p>
                    <p
                        v-else-if="instrumentsError"
                        class="message error-message"
                    >
                        {{ instrumentsError }}
                    </p>
                    <ul v-else class="instrument-list">
                        <li
                            v-for="instrument in instruments"
                            :key="instrument.id"
                        >
                            <strong>#{{ instrument.id }}</strong>
                            <span>{{ instrument.symbol }}</span>
                            <small>{{ instrument.currency }}</small>
                        </li>
                    </ul>
                    <p class="help-text">
                        Il CSV demo include anche uno strumento inesistente e
                        una quantità negativa per mostrare gli scarti.
                    </p>
                </div>
            </div>

            <div
                v-if="importStatus"
                class="status-box"
                :class="`status-${importStatus.status}`"
            >
                <div class="status-line">
                    <div>
                        <span class="status-label">{{ statusLabel }}</span>
                        <strong>Import #{{ importStatus.id }}</strong>
                    </div>
                    <span>{{ progressLabel }}</span>
                </div>

                <div
                    class="progress-track"
                    :class="{ indeterminate: importStatus.progress === null }"
                    role="progressbar"
                    :aria-valuenow="importStatus.progress ?? undefined"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <span
                        :style="{
                            width:
                                importStatus.progress === null
                                    ? '35%'
                                    : `${importStatus.progress}%`,
                        }"
                    ></span>
                </div>

                <div class="status-metrics">
                    <span
                        ><strong>{{ importStatus.total_rows }}</strong>
                        totali</span
                    >
                    <span
                        ><strong>{{ importStatus.processed_rows }}</strong>
                        importate</span
                    >
                    <span
                        ><strong>{{ importStatus.failed_rows }}</strong>
                        scartate</span
                    >
                    <span
                        ><strong>{{ importStatus.completed_chunks }}</strong>
                        chunk completati</span
                    >
                </div>

                <p v-if="pollingError" class="message error-message">
                    Polling temporaneamente non disponibile:
                    {{ pollingError }}
                </p>
            </div>

            <div
                v-if="importStatus && importStatus.failed_rows > 0"
                class="error-preview"
                aria-labelledby="errors-title"
            >
                <div class="section-heading compact">
                    <h3 id="errors-title">Righe scartate</h3>
                    <span v-if="importErrorsMeta.total > 0" class="muted">
                        {{ importErrorsMeta.from }}–{{ importErrorsMeta.to }} di
                        {{ importErrorsMeta.total }}
                    </span>
                </div>
                <p v-if="importErrorsError" class="message error-message">
                    Impossibile caricare gli scarti:
                    {{ importErrorsError }}
                </p>
                <p
                    v-if="importErrorsLoading && importErrors.length === 0"
                    class="muted"
                >
                    Caricamento righe scartate…
                </p>
                <div v-if="importErrors.length > 0" class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Riga</th>
                                <th>Errore</th>
                                <th>Dati originali</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in importErrors" :key="row.id">
                                <td>#{{ row.row_number }}</td>
                                <td>{{ row.errors.join(', ') }}</td>
                                <td>
                                    <code>{{
                                        row.raw_data?.join(', ') ?? '—'
                                    }}</code>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    v-if="importErrorsMeta.last_page > 1"
                    class="pagination"
                    aria-label="Paginazione righe scartate"
                >
                    <button
                        class="pagination-button"
                        type="button"
                        :disabled="
                            importErrorsLoading ||
                            importErrorsMeta.current_page === 1
                        "
                        @click="
                            changeImportErrorsPage(
                                importErrorsMeta.current_page - 1,
                            )
                        "
                    >
                        Precedente
                    </button>
                    <span>
                        Pagina {{ importErrorsMeta.current_page }} di
                        {{ importErrorsMeta.last_page }}
                    </span>
                    <button
                        class="pagination-button"
                        type="button"
                        :disabled="
                            importErrorsLoading ||
                            importErrorsMeta.current_page ===
                                importErrorsMeta.last_page
                        "
                        @click="
                            changeImportErrorsPage(
                                importErrorsMeta.current_page + 1,
                            )
                        "
                    >
                        Successiva
                    </button>
                </nav>
            </div>
        </section>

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
                    :disabled="
                        analyticsLoading || selectedInstrumentId === null
                    "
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
                        <strong>{{
                            formatNumber(analyticsTotals.trades)
                        }}</strong>
                    </article>
                    <article>
                        <span>Volume</span>
                        <strong>{{
                            formatNumber(analyticsTotals.volume)
                        }}</strong>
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
    </main>
</template>

<style scoped>
:global(*) {
    box-sizing: border-box;
}

:global(body) {
    margin: 0;
    color: #172033;
    background: #f4f6f9;
}

:global(button),
:global(input),
:global(select) {
    font: inherit;
}

.page-shell {
    width: min(1180px, calc(100% - 32px));
    margin: 0 auto;
    padding: 48px 0 72px;
}

.page-header,
.section-heading,
.status-line {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
}

.page-header {
    margin-bottom: 28px;
}

h1,
h2,
h3,
p {
    margin-top: 0;
}

h1 {
    margin-bottom: 10px;
    font-size: clamp(2rem, 5vw, 3.5rem);
    line-height: 1;
    letter-spacing: -0.045em;
}

h2 {
    margin-bottom: 0;
    font-size: 1.45rem;
}

h3 {
    margin-bottom: 12px;
    font-size: 1rem;
}

.eyebrow,
.step {
    margin-bottom: 8px;
    color: #2463eb;
    font-size: 0.75rem;
    font-weight: 800;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.intro {
    max-width: 650px;
    margin-bottom: 0;
    color: #657087;
    line-height: 1.6;
}

.environment-badge,
.instrument-badge,
.status-label {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
}

.environment-badge {
    padding: 9px 13px;
    color: #375071;
    background: #e8edf5;
    white-space: nowrap;
}

.panel {
    margin-top: 20px;
    padding: 28px;
    border: 1px solid #dde3ec;
    border-radius: 16px;
    background: #ffffff;
    box-shadow: 0 12px 35px rgb(33 46 70 / 6%);
}

.section-heading {
    align-items: center;
    margin-bottom: 24px;
}

.section-heading.compact {
    margin-bottom: 12px;
}

.text-link {
    color: #2463eb;
    font-size: 0.9rem;
    font-weight: 700;
    text-decoration: none;
}

.text-link:hover {
    text-decoration: underline;
}

.import-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(280px, 0.9fr);
    gap: 20px;
}

.upload-box,
.instrument-box,
.status-box,
.error-preview {
    border: 1px solid #e1e6ee;
    border-radius: 12px;
    background: #fafbfc;
}

.upload-box,
.instrument-box {
    padding: 22px;
}

.upload-box {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

label {
    color: #35415a;
    font-size: 0.82rem;
    font-weight: 700;
}

input[type='file'] {
    width: 100%;
    margin-top: 8px;
    padding: 13px;
    border: 1px dashed #aeb9ca;
    border-radius: 9px;
    color: #657087;
    background: #ffffff;
}

.help-text,
.muted {
    color: #758096;
    font-size: 0.8rem;
    line-height: 1.55;
}

.help-text {
    margin: 12px 0 18px;
}

code {
    color: #334260;
    font-size: 0.78rem;
}

.primary-button,
.secondary-button {
    border: 0;
    border-radius: 9px;
    font-weight: 750;
    cursor: pointer;
}

.primary-button {
    padding: 11px 17px;
    color: #ffffff;
    background: #2463eb;
}

.secondary-button {
    align-self: end;
    padding: 10px 16px;
    color: #ffffff;
    background: #172033;
}

button:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.instrument-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.instrument-list li {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: 7px;
    align-items: center;
    padding: 8px 10px;
    border-radius: 8px;
    color: #526078;
    background: #ffffff;
    font-size: 0.8rem;
}

.instrument-list strong {
    color: #2463eb;
}

.instrument-list small {
    color: #8c96a9;
}

.status-box,
.error-preview {
    margin-top: 20px;
    padding: 20px;
}

.status-label {
    margin-right: 10px;
    padding: 5px 9px;
    color: #1f5d45;
    background: #dff5e9;
}

.status-completed_with_errors .status-label {
    color: #895110;
    background: #fff0cc;
}

.status-failed .status-label {
    color: #9b3232;
    background: #fee3e3;
}

.status-line {
    align-items: center;
}

.progress-track {
    height: 9px;
    margin: 18px 0;
    overflow: hidden;
    border-radius: 999px;
    background: #e5e9ef;
}

.progress-track span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: #2463eb;
    transition: width 250ms ease;
}

.progress-track.indeterminate span {
    animation: loading 1.2s ease-in-out infinite alternate;
}

@keyframes loading {
    from {
        transform: translateX(-100%);
    }
    to {
        transform: translateX(280%);
    }
}

.status-metrics {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 24px;
    color: #657087;
    font-size: 0.82rem;
}

.status-metrics strong {
    color: #172033;
}

.message {
    margin: 14px 0 0;
    font-size: 0.82rem;
}

.error-message {
    color: #a43333;
}

.filters {
    display: grid;
    grid-template-columns: 1.35fr repeat(3, minmax(130px, 0.8fr)) auto;
    gap: 12px;
    align-items: end;
}

.filters label {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.filters input,
.filters select {
    width: 100%;
    min-height: 41px;
    padding: 8px 10px;
    border: 1px solid #cfd6e2;
    border-radius: 8px;
    color: #26334b;
    background: #ffffff;
}

.instrument-badge {
    padding: 7px 10px;
    color: #29534a;
    background: #e3f3ee;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin: 24px 0 16px;
}

.summary-grid article {
    padding: 16px;
    border: 1px solid #e1e6ee;
    border-radius: 10px;
    background: #fafbfc;
}

.summary-grid span {
    display: block;
    margin-bottom: 6px;
    color: #798399;
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
}

.summary-grid strong {
    font-size: 1.2rem;
}

.table-scroll {
    overflow-x: auto;
}

.pagination {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 16px;
    color: #657087;
    font-size: 0.8rem;
}

.pagination-button {
    padding: 7px 11px;
    border: 1px solid #cfd6e2;
    border-radius: 7px;
    color: #26334b;
    background: #ffffff;
    cursor: pointer;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.84rem;
}

th,
td {
    padding: 11px 12px;
    border-bottom: 1px solid #e7eaf0;
    text-align: left;
    white-space: nowrap;
}

th {
    color: #748097;
    font-size: 0.7rem;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}

tbody tr:last-child td {
    border-bottom: 0;
}

@media (max-width: 900px) {
    .import-grid,
    .filters {
        grid-template-columns: 1fr 1fr;
    }

    .secondary-button {
        align-self: stretch;
    }
}

@media (max-width: 620px) {
    .page-shell {
        width: min(100% - 20px, 1180px);
        padding-top: 28px;
    }

    .page-header,
    .section-heading,
    .status-line {
        align-items: flex-start;
        flex-direction: column;
        gap: 12px;
    }

    .panel {
        padding: 20px;
    }

    .import-grid,
    .filters,
    .summary-grid {
        grid-template-columns: 1fr;
    }

    .pagination {
        justify-content: space-between;
    }
}
</style>
