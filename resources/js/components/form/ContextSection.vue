<script setup lang="ts">
import { ref, watch, useId } from 'vue'
import { ChevronDown, Check } from '@lucide/vue'
const p = defineProps<{ title: string, filled: boolean, issue: boolean }>()
const open = ref(p.issue)
const id = useId()
watch(() => p.issue, value => { if (value) open.value = true })
</script>
<template>
    <section class="context-section">
        <h3>
            <button type="button" class="context-head" :aria-expanded="open" :aria-controls="id" @click="open = !open">
                <span class="context-icon"><slot name="icon" /></span>
                <span>{{ title }}</span>
                <Check v-if="filled && !issue" class="complete" :size="17" />
                <ChevronDown :size="17" />
            </button>
        </h3>
        <div v-show="open" :id class="stack fields"><slot /></div>
    </section>
</template>
<style scoped>
.context-section { background:var(--surface); border-radius:17px; border:1px solid var(--edge); min-width:0; }
.context-head { display:flex; text-align:left; width:100%; align-items:center; gap:11px; line-height:1.35; padding:13px 15px; border-radius:16px; font-size:15px; font-weight:690; letter-spacing:-.02em; }
.context-head > span:nth-child(2) { flex:1; }
.context-icon { display:grid; place-items:center; width:32px; height:32px; flex-shrink:0; background:var(--wash); color:var(--violet); border-radius:10px; }
.context-head:hover, .context-head[aria-expanded=true] { color:var(--violet); }
.context-head[aria-expanded=true] .context-icon { background:var(--tint); }
.context-head[aria-expanded=true] > svg:last-child { transform:rotate(180deg); }
.complete { color:var(--green); }
.fields { padding:3px 16px 18px; gap:16px; }
</style>
