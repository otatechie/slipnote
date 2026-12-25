import { ref } from 'vue'

// Whether the last thing used was a finger or a mouse. Someone on a keyboard
// wants the panel, not the trip, so what they open and shut doesn't animate.
export const tapped = ref(true)

// Clicks made with a key, or by a screen reader, have a detail of 0.
window.addEventListener('click', (e) => { tapped.value = e.detail > 0 }, true)
window.addEventListener('keydown', () => { tapped.value = false }, true)
