<script setup lang="ts">
import { computed } from 'vue'
import { History } from '@lucide/vue'
import { useUI } from '@/lib/ui'

const p = defineProps<{ milestones: {month: string, minimum: number}[] }>()
const { t, month, locale } = useUI({
    history: ['Earlier submissions', 'Eerdere bijdragen', 'Contributions antérieures', 'Frühere Einträge'],
    area: ['Belgium and the Netherlands', 'België en Nederland', 'Belgique et Pays-Bas', 'Belgien und die Niederlande'],
    why: [
        'We couldn’t verify the pay periods on earlier forms. These contributions stay separate from the new comparisons.',
        'De loonperiodes op de vroegere formulieren zijn onzeker. Daarom houden we deze bijdragen apart van de nieuwe vergelijkingen.',
        'Les périodes de paie des anciens formulaires restent à confirmer. Ces contributions restent séparées des nouvelles comparaisons.',
        'Die Abrechnungszeiträume der früheren Formulare sind unklar. Diese Beiträge bleiben von den neuen Vergleichen getrennt.',
    ],
    cumulative: ['Total submissions by date, rounded down to hundreds', 'Totaal tot die datum, naar beneden afgerond op honderdtallen', 'Cumul à chaque date, arrondi à la centaine inférieure', 'Gesamtzahl bis zum jeweiligen Monat, auf Hunderter abgerundet'],
})
const total = computed(() => p.milestones.at(-1)!.minimum)
const count = (value: number) => value.toLocaleString(locale.value === 'en' ? 'en-IE' : locale.value, {useGrouping:true}) + '+'
</script>
<template>
    <aside class="past" :aria-label="t.history">
        <header><History :size="17" /> {{ t.history }}</header>
        <div class="milestones">
            <div class="past-total">
                <strong class="num">{{ count(total) }}</strong>
                <span>{{ t.area }}</span>
            </div>
            <figure>
                <figcaption class="sr-only">{{ t.cumulative }}</figcaption>
                <ol>
                    <li v-for="item in milestones" :key="item.month">
                        <span class="num">{{ count(item.minimum) }}</span>
                        <i :style="{height: (item.minimum / total * 78) + 'px'}" />
                        <time :datetime="item.month">{{ month(item.month) }}</time>
                    </li>
                </ol>
            </figure>
        </div>
        <p>{{ t.why }}</p>
    </aside>
</template>
<style scoped>
.past {
    align-self: stretch; display: flex; flex-direction: column; justify-content: center; gap: 20px;
    background: light-dark(#ffffffa8,#232442bd); border: 1px solid light-dark(#ffffffeb,#ffffff21);
    box-shadow: inset 0 1px #ffffff16, 0 12px 52px #3732780a;
    border-radius: 27px; padding: 27px clamp(23px,2.4vw,36px); min-width: 0;
}
.past header { display: flex; align-items: center; gap: 9px; color: var(--violet); font-weight: 680; font-size: 15px; }
.milestones { display: flex; align-items: center; gap: 12px 28px; }
.past-total { display: grid; max-width: 46%; }
.past-total strong { font-size: clamp(44px,4.4vw,64px); letter-spacing: -.06em; font-weight: 755; line-height: 1.18; }
.past-total span { color: var(--muted); line-height: 1.55; font-size: 14px; font-weight: 580; }
figure { margin: 0; flex: 1; min-width: 0; }
ol { display: flex; align-items: end; justify-content: space-between; gap: 6px; }
li { display: grid; justify-items: center; gap: 7px; text-align: center; font-size: 12px; font-weight: 705; flex: 1; }
li i {
    width: 65%; max-width: 34px; border-radius: 8px 8px 3px 3px;
    background: linear-gradient(160deg, #574cf6, #a9a0ff 99%); box-shadow: inset 2px 3px 4px #ffffff3b;
}
li:nth-last-child(n+3) i { background: linear-gradient(150deg,#6392ff,#addbff); }
li:last-child i { background: linear-gradient(160deg,#7954f9,#d4afff); }
li time { color: var(--muted); font-size: 11px; font-weight: 580; line-height: 1.35; }
p { border-top: 1px solid var(--edge); padding-top: 15px; color: var(--copy); font-size: 14px; line-height: 1.65; }
@media (min-width:786px) and (max-width:1130px), (max-width:580px) {
    .past { gap: 13px; padding: 22px; }
    .milestones { display: grid; gap: 12px; }
    .past-total { display: flex; align-items: center; gap: 16px; max-width: none; }
    .past-total strong { font-size: clamp(36px,10.5vw,47px); }
    .past-total span { max-width: 20ch; font-size: 13px; line-height: 1.4; }
    li i { max-width: 41px; }
    p { font-size: 13px; }
}
</style>
