<script setup>
// Wraps a v-if'd dialog so it opens and closes softly. Inside, mark the backdrop
// .pop-scrim and the panel .pop-panel (see app.css). The times are given here
// because Vue only watches the outer element, and it's the inner two that move.
import { tapped } from './lastInput'
</script>

<template>
    <Transition name="pop" :css="tapped" :duration="{ enter: 280, leave: 200 }">
        <slot />
    </Transition>
</template>
