<script setup>
import { ref, onMounted } from 'vue'

const instruments = ref([])
const loading = ref(true)
const error = ref(null)

onMounted(async () => {
    try {
        const response = await fetch('/api/instruments')

        if (!response.ok) {
            throw new Error('API error')
        }

        instruments.value = await response.json()

    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
})
</script>


<template>

    <div>

        <h1>Instruments</h1>

        <p v-if="loading">
            Loading...
        </p>

        <p v-if="error">
            Error: {{ error }}
        </p>


        <ul v-if="!loading">

            <li
                v-for="instrument in instruments"
                :key="instrument.id"
            >
                {{ instrument.symbol }}
            </li>

        </ul>

    </div>

</template>