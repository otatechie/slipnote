<script setup>
// Kubai line icons (MIT, resources/icons/LICENSE). Blade draws from the same
// file through App\Support\Icon, so keep the two in step.
import icons from '../../icons/kubai.json'

defineProps({
    name: { type: String, required: true },
    // Kubai draws at 2; a touch more holds its own beside semibold text at 16px.
    stroke: { type: Number, default: 2.25 },
})
</script>

<template>
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" :stroke-width="stroke"
        stroke-linecap="round" stroke-linejoin="round" v-html="icons[name]" />
</template>
