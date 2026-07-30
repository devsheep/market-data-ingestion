<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';

import { errorMessage, responseError } from '@/lib/api';
import type {
    ImportErrorRow,
    ImportErrorsMeta,
    ImportErrorsResponse,
    ImportStarted,
    ImportState,
    ImportStatus,
    Instrument,
} from '@/types';

defineProps<{
    instruments: Instrument[];
    instrumentsLoading: boolean;
    instrumentsError: string | null;
}>();

const emit = defineEmits<{
    completed: [];
}>();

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
                emit('completed');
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

onBeforeUnmount(clearPolling);
</script>

<template>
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
                <p v-else-if="instrumentsError" class="message error-message">
                    {{ instrumentsError }}
                </p>
                <ul v-else class="instrument-list">
                    <li v-for="instrument in instruments" :key="instrument.id">
                        <strong>#{{ instrument.id }}</strong>
                        <span>{{ instrument.symbol }}</span>
                        <small>{{ instrument.currency }}</small>
                    </li>
                </ul>
                <p class="help-text">
                    Il CSV demo include anche uno strumento inesistente e una
                    quantità negativa per mostrare gli scarti.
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
                    ><strong>{{ importStatus.total_rows }}</strong> totali</span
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
                    ><strong>{{ importStatus.completed_chunks }}</strong> chunk
                    completati</span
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
</template>
