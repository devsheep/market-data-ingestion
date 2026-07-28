<script setup lang="ts">
import { ref } from 'vue';
</script>

<template>
  <Head title="Market Data Ingestion" />
  <div class="min-h-screen bg-slate-50 text-slate-900 p-6">
    <div class="mx-auto max-w-6xl space-y-8">
      <header class="rounded-3xl bg-white p-8 shadow-sm">
        <h1 class="text-3xl font-semibold">Market Data Ingestion</h1>
        <p class="mt-2 text-slate-600">
          Usa questa interfaccia per chiamare le API e testare gli endpoint via browser o Postman.
        </p>
      </header>

      <section class="grid gap-6 lg:grid-cols-2">
        <article class="rounded-3xl bg-white p-6 shadow-sm">
          <h2 class="text-xl font-semibold">Instrument API</h2>
          <div class="mt-4 space-y-4">
            <button class="w-full rounded-xl bg-slate-900 px-4 py-3 text-white hover:bg-slate-700" type="button" @click="getInstruments">
              GET /api/instruments
            </button>

            <form @submit.prevent="createInstrument" class="space-y-3">
              <label class="block">
                <span class="text-sm font-medium text-slate-700">Symbol</span>
                <input v-model="instrumentForm.symbol" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </label>
              <label class="block">
                <span class="text-sm font-medium text-slate-700">Name</span>
                <input v-model="instrumentForm.name" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </label>
              <label class="block">
                <span class="text-sm font-medium text-slate-700">Currency</span>
                <input v-model="instrumentForm.currency" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </label>
              <button class="w-full rounded-xl bg-emerald-600 px-4 py-3 text-white hover:bg-emerald-500" type="submit">
                POST /api/instruments
              </button>
            </form>

            <div class="grid gap-3">
              <label class="block">
                <span class="text-sm font-medium text-slate-700">Instrument ID</span>
                <input v-model="instrumentId" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </label>
              <div class="grid gap-2">
                <button class="rounded-xl bg-sky-600 px-4 py-3 text-white hover:bg-sky-500" type="button" @click="getInstrument">
                  GET /api/instruments/{id}
                </button>
                <button class="rounded-xl bg-rose-600 px-4 py-3 text-white hover:bg-rose-500" type="button" @click="deleteInstrument">
                  DELETE /api/instruments/{id}
                </button>
              </div>
            </div>
          </div>
        </article>

        <article class="rounded-3xl bg-white p-6 shadow-sm">
          <h2 class="text-xl font-semibold">Instrument Operations</h2>
          <div class="mt-4 space-y-4">
            <label class="block">
              <span class="text-sm font-medium text-slate-700">Instrument ID</span>
              <input v-model="updateForm.id" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </label>
            <label class="block">
              <span class="text-sm font-medium text-slate-700">New Name</span>
              <input v-model="updateForm.name" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </label>
            <label class="block">
              <span class="text-sm font-medium text-slate-700">New Currency</span>
              <input v-model="updateForm.currency" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </label>
            <button class="w-full rounded-xl bg-violet-600 px-4 py-3 text-white hover:bg-violet-500" type="button" @click="updateInstrument">
              PATCH /api/instruments/{id}
            </button>

            <div class="border-t border-slate-200 pt-4">
              <label class="block">
                <span class="text-sm font-medium text-slate-700">Stats Instrument ID</span>
                <input v-model="statsId" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
              </label>
              <button class="w-full rounded-xl bg-indigo-600 px-4 py-3 text-white hover:bg-indigo-500" type="button" @click="getStats">
                GET /api/instruments/{id}/stats
              </button>
            </div>
          </div>
        </article>
      </section>

      <section class="grid gap-6 lg:grid-cols-2">
        <article class="rounded-3xl bg-white p-6 shadow-sm">
          <h2 class="text-xl font-semibold">Trade Import</h2>
          <p class="mt-2 text-slate-600">Carica un file CSV e invia la richiesta a /api/trades/import.</p>
          <div class="mt-4 space-y-4">
            <label class="block">
              <span class="text-sm font-medium text-slate-700">CSV File</span>
              <input type="file" accept=".csv" @change="onFileChange" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2" />
            </label>
            <button class="w-full rounded-xl bg-rose-600 px-4 py-3 text-white hover:bg-rose-500" type="button" @click="importTrades">
              POST /api/trades/import
            </button>
          </div>
        </article>

        <article class="rounded-3xl bg-white p-6 shadow-sm">
          <h2 class="text-xl font-semibold">Risultato API</h2>
          <p class="mt-2 text-slate-600">La risposta JSON dell'API viene mostrata qui sotto.</p>
          <div class="mt-4 rounded-3xl bg-slate-950 p-4 text-slate-50">
            <pre class="whitespace-pre-wrap break-words text-sm">{{ loading ? 'Loading...' : apiResponse || 'Nessuna chiamata ancora effettuata.' }}</pre>
          </div>
          <p v-if="error" class="mt-3 rounded-xl bg-rose-100 px-4 py-3 text-sm text-rose-800">
            Errore: {{ error }}
          </p>
        </article>
      </section>
    </div>
  </div>
</template>
