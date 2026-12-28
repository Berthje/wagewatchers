<script setup lang="ts">
import { ChevronRight, Clock3, KeyRound, MonitorCheck, MonitorSmartphone, ShieldCheck, Trash2, Unplug } from '@lucide/vue'
import { ownership } from '@/copy/ownership'
import { accessTime, role, type AccessAction } from '@/lib/ownerData'
import { useUI } from '@/lib/ui'
import type { Entry } from '@/lib/types'

defineProps<{ entry: Entry, count: number, fresh: boolean }>()
const emit = defineEmits<{ action: [name: AccessAction], pair: [], verify: [] }>()
const { t, locale, catalog, month } = useUI(ownership)
</script>

<template>
    <div class="stack menu">
        <div class="scope">
            <h3>{{ role(entry, catalog) }}</h3>
            <p class="sub">{{ catalog.countries[entry.input.country].label }} · {{ month(entry.input.effective_month) }}</p>
            <p v-if="entry.access.expires_at" class="row"><Clock3 :size="16" />{{ t.until }} {{ accessTime(entry.access.expires_at, locale) }}</p>
            <p v-if="entry.access.remembered_until" class="row"><MonitorCheck :size="16" />{{ t.remembered }} {{ accessTime(entry.access.remembered_until, locale, true) }}</p>
        </div>
        <div v-if="!fresh">
            <p class="sub">{{ entry.access.mode === 'temporary' ? t.limited : t.fresh }}</p>
            <button type="button" class="text-action" @click="emit('verify')"><ShieldCheck />{{ t.verify }}</button>
        </div>
        <template v-if="entry.access.mode === 'owner'">
            <div class="list">
                <button type="button" @click="emit('pair')"><MonitorSmartphone />{{ t.otherDevice }}<ChevronRight /></button>
                <button v-if="!entry.access.remembered_until" type="button" @click="emit('action','remember')"><MonitorCheck />{{ t.remember }}<ChevronRight /></button>
                <button type="button" @click="emit('action','revoke')"><Unplug />{{ t.revoke }}<ChevronRight /></button>
                <button type="button" @click="emit('action','rotate')"><KeyRound />{{ t.rotate }}<ChevronRight /></button>
            </div>
            <div class="list erase">
                <button v-if="count > 1" type="button" @click="emit('action','deletePeriod')"><Trash2 />{{ t.deletePeriod }}<ChevronRight /></button>
                <button type="button" @click="emit('action','deleteHistory')"><Trash2 />{{ t.deleteHistory }}<ChevronRight /></button>
            </div>
        </template>
    </div>
</template>

<style scoped>
.scope { background: var(--air); padding: 18px; border-radius: 17px; }
.scope h3 { margin-bottom: 4px; }
.scope .row { font-size: 13px; font-weight: 630; color: var(--violet); margin-top: 11px; }
.text-action { margin-top: 10px; }
.list button { display: flex; width: 100%; align-items: center; min-height: 53px; gap: 12px; font-size: 15px; font-weight: 635; padding: 11px 6px; border-block-end: 1px solid var(--edge); text-align: left; }
.list button:hover { color: var(--violet); background: var(--wash); }
.list svg { width: 18px; }
.list svg:last-child { color: var(--muted); margin-left: auto; width: 16px; }
.erase, .erase button:hover { color: var(--warning); }
</style>
