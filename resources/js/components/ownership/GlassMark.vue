<script setup lang="ts">
defineProps<{ mail?: boolean }>()
</script>

<template>
    <svg viewBox="0 0 440 270" class="glass" aria-hidden="true" focusable="false">
        <defs>
            <radialGradient id="glass-shadow">
                <stop stop-color="#5643c8" stop-opacity=".24" />
                <stop offset="1" stop-color="#6955dd" stop-opacity="0" />
            </radialGradient>
            <linearGradient id="glass-prism" x2="1" y2=".79">
                <stop stop-color="#aeeaff" /><stop offset=".23" stop-color="#8eafff" />
                <stop offset=".49" stop-color="#6451f0" /><stop offset=".82" stop-color="#926aff" />
                <stop offset="1" stop-color="#ebc4ff" />
            </linearGradient>
            <linearGradient id="glass-side" x2=".95" y2=".3">
                <stop stop-color="#7cafff" /><stop offset=".21" stop-color="#5241e5" />
                <stop offset=".54" stop-color="#3d27a7" /><stop offset=".85" stop-color="#7042dd" />
                <stop offset="1" stop-color="#8d7aff" />
            </linearGradient>
            <linearGradient id="glass-light" x2=".3" y2="1">
                <stop stop-color="#e6fdff" /><stop offset="1" stop-color="#cbaaff" />
            </linearGradient>
            <linearGradient id="glass-bars" x2="1" y2=".13">
                <stop stop-color="#6daaff" /><stop offset=".52" stop-color="#6350fa" /><stop offset="1" stop-color="#c297fd" />
            </linearGradient>
            <path id="glass-key" fill-rule="evenodd" clip-rule="evenodd" d="M189 109A70 70 0 1 0 189 151H251L267 166L283 151L300 167L317 150L333 165L349 148L357 156L379 134V124L364 109ZM97 106a24 24 0 1 1 0 48 24 24 0 1 1 0-48" />
            <clipPath id="glass-cut"><use href="#glass-key" clip-rule="evenodd" /></clipPath>
        </defs>
        <ellipse cx="221" cy="247" rx="161" ry="15" fill="url(#glass-shadow)" />
        <path v-for="i in 44" :key="i" :d="'M' + (i*9.5+5) + ' 204v-' + (5 + 96 * Math.sin(Math.PI * i / 45)**2)"
            :stroke="i < 20 ? '#8bb3ff' : '#aa84ff'" stroke-width="6" stroke-linecap="round" opacity=".17" />
        <g v-if="!mail" transform="translate(440 0) scale(-1 1) rotate(29 220 130)">
            <use href="#glass-key" transform="translate(4 13)" fill="url(#glass-side)" stroke="#766af0" stroke-width="1" />
            <use href="#glass-key" v-for="n in 9" :key="n" :transform="'translate(' + (.4*(10-n)) + ' ' + (1.3*(10-n)) + ')'" fill="url(#glass-side)" />
            <use href="#glass-key" fill="url(#glass-prism)" stroke="#e6edff" stroke-width="2" />
            <g clip-path="url(#glass-cut)">
                <path d="M44 76L115 105L187 80L121 51Z" fill="#ecffff" opacity=".46" />
                <path d="M115 105L191 157L174 81Z" fill="#3f31d6" opacity=".28" />
                <path d="M115 105L140 201L191 157Z" fill="#cbdfff" opacity=".37" />
                <path d="M115 105L53 154L100 216L140 201Z" fill="#4338f5" opacity=".27" />
                <path d="M170 68L197 182L219 90Z" fill="#fffffe" opacity=".25" />
                <path d="M186 112H364L377 126H199Z" fill="#ebf6ff" opacity=".45" />
                <path d="M199 125H377L347 157H187Z" fill="#462fe7" opacity=".24" />
                <path d="M288 99L246 181H264L305 99ZM324 99L286 181H292L333 99Z" fill="white" opacity=".28" />
                <path d="M44 147L189 75M46 81L140 201M186 112L375 112M199 126H380" fill="none" stroke="#faffff" opacity=".47" />
                <circle cx="97" cy="130" r="25" fill="none" stroke="#e3e7ff" stroke-width="2.5" />
            </g>
            <path d="M58 123A64 64 0 0 1 121 66" fill="none" stroke="white" opacity=".8" stroke-linecap="round" stroke-width="2" />
        </g>
        <g v-else transform="rotate(-9 220 144)">
            <rect x="101" y="77" width="246" height="154" rx="18" fill="url(#glass-side)" />
            <path d="M96 99Q96 88 107 81L205 24Q215 18 227 24L327 81Q340 88 340 99V204Q340 222 323 222H113Q96 222 96 205Z" fill="url(#glass-prism)" stroke="#d9daff" stroke-width="2" />
            <rect x="130" y="40" width="174" height="128" rx="12" fill="url(#glass-light)" stroke="#fafaff" stroke-width="2" />
            <path d="M155 66H221M155 84H274M155 102H252" stroke="#6562df" stroke-width="8" opacity=".45" stroke-linecap="round" />
            <path d="M96 93L223 169L340 93V205Q340 222 323 222H113Q96 222 96 205Z" fill="url(#glass-prism)" stroke="#d7ddff" stroke-width="2" />
            <path d="M97 97L194 156L100 214Z" fill="#4831dd" opacity=".45" />
            <path d="M339 97L243 155L337 215Z" fill="#532be4" opacity=".36" />
            <path d="M101 216L201 149Q217 138 233 149L334 217" fill="url(#glass-prism)" stroke="#d9dcff" stroke-width="1.8" />
            <path d="M121 218L214 145L273 218Z" fill="#d2e7ff" opacity=".25" />
        </g>
        <path d="M76 34v26m-13-13h26m277 111v16m-8-8h16" fill="none" stroke="var(--active)" stroke-width="2" stroke-linecap="round" opacity=".56" />
    </svg>
</template>

<style scoped>
.glass { display: block; width: 100%; max-width: 425px; height: auto; overflow: visible; pointer-events: none; user-select: none; }
</style>
