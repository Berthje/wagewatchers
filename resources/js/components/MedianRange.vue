<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue'
import { explore } from '@/copy/explore'
import { useUI } from '@/lib/ui'

defineProps<{ band: [number, number], digits: number }>()
const { t, money } = useUI(explore)
</script>

<template>
    <section class="median-prism">
        <h2><ShieldCheck :size="21" />{{ t.medianRangeTitle }}</h2>
        <p>{{ t.medianRangeHelp }}</p>
        <div class="limits num" aria-hidden="true">
            <div class="beam"><i></i><i></i></div>
            <span>{{ money(band[0],digits,undefined,'lower') }}</span>
            <span>{{ money(band[1],digits,undefined,'upper') }}</span>
        </div>
    </section>
</template>

<style scoped>
.median-prism {
    display: grid; align-self: center; gap: 12px; min-width: 0;
    background: light-dark(#ffffffac,#21213db8); border-radius: 25px; padding: clamp(20px,3vw,34px);
    border: 1px solid light-dark(#ffffffed,#474769); box-shadow: 0 12px 42px #3622c309;
}
h2 { display: flex; align-items: center; gap: 10px; font-size: clamp(20px,1.8vw,25px); }
h2 svg { color: var(--violet); }
p { color: var(--copy); max-width: 53ch; font-size: 15px; line-height: 1.65; }
.limits {
    display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px;
    margin-top: 12px; font-weight: 720; font-size: clamp(15px,1.45vw,19px); letter-spacing: -.03em;
}
.limits span { overflow-wrap: anywhere; }
.limits span:last-child { text-align: right; }
.beam {
    grid-column: 1/-1; margin: 4px 11px; height: 12px; position: relative; display: flex; align-items: center;
    justify-content: space-between; background: linear-gradient(98deg,#3794f7,#6f58ff 58%,#ad51ec);
    box-shadow: 0 4px 14px #7457ed33;
}
.beam::before,.beam::after { content: ''; position: absolute; inset: 0; }
.beam::before { background: #ffffff60; clip-path: polygon(0 0,100% 0,72% 54%,32% 30%,15% 80%,0 35%); }
.beam::after { background: #2926a53d; clip-path: polygon(0 100%,32% 30%,48% 89%,72% 54%,100% 8%,100% 100%); }
.beam i {
    width: 21px; height: 21px; border-radius: 6px; transform: rotate(45deg); z-index: 1;
    border: 3px solid var(--surface); background: linear-gradient(135deg,#83dafa,#426afd);
    box-shadow: 0 0 0 1px #5585ff88, 3px 4px 11px #474bea33; margin-inline: -10px;
}
.beam i:last-child { background: linear-gradient(135deg,#eca1fc,#8a3ace); box-shadow: 0 0 0 1px #b15bee88, 3px 4px 11px #8f4acd33; }
@media (max-width: 640px) {
    .median-prism { gap: 9px; margin-top: 6px; padding: 18px; border-radius: 19px; }
    p { font-size: 14px; }
    .limits { margin-top: 5px; font-size: 14px; gap: 9px; }
}
</style>
