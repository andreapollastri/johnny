<x-ready-page :$theme title="Files">
<x-slot:style>
.file { transform-box: fill-box; transform-origin: 50% 100%; animation: peek 7s infinite cubic-bezier(.3, 0, .2, 1); }
.file:nth-of-type(2) { animation-delay: -4.6s; }
.file:nth-of-type(3) { animation-delay: -2.3s; }
.pail { transform-origin: 180px 262px; animation: bounce 2.333s infinite; }
@keyframes peek { 0%, 62%, 82%, 100% { transform: none; } 70% { transform: translateY(-34px) rotate(var(--lean)); } 76% { transform: translateY(-26px) rotate(calc(var(--lean) * -.6)); } 88% { transform: translateY(-4px); } }
@keyframes bounce { 0%, 60%, 100% { transform: none; } 78% { transform: scale(1.012, .985); } 88% { transform: scale(.995, 1.008); } }
</x-slot>
<svg viewBox="0 0 360 280" aria-hidden="true">
<ellipse cx="180" cy="262" rx="104" ry="9" fill="var(--ground)"/>
<g class="pail">
<path d="M98 130C98 22 262 22 262 130" fill="none" stroke="var(--metal)" stroke-width="6" stroke-linecap="round"/>
<ellipse cx="180" cy="130" rx="86" ry="17" fill="var(--inside)"/>
<g class="file" style="--lean: -7deg">
<g transform="rotate(-13 138 170)">
<path d="M113 84h36l12 12v80h-48z" fill="var(--paper)" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<path d="M149 84v12h12" fill="none" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<path d="M122 106h28M122 115h20" stroke="#5aa9e6" stroke-width="4" stroke-linecap="round"/>
</g>
</g>
<g class="file" style="--lean: 6deg">
<g transform="rotate(12 224 170)">
<path d="M200 86h36l12 12v80h-48z" fill="var(--paper)" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<path d="M236 86v12h12" fill="none" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<path d="M216 122v-16l14-3v15" fill="none" stroke="#e8709a" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
<circle cx="212.5" cy="122" r="4" fill="#e8709a"/><circle cx="226.5" cy="118" r="4" fill="#e8709a"/>
</g>
</g>
<g class="file" style="--lean: 4deg">
<path d="M156 74h36l12 12v80h-48z" fill="var(--paper)" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<path d="M192 74v12h12" fill="none" stroke="var(--lines)" stroke-width="2" stroke-linejoin="round"/>
<circle cx="170" cy="95" r="4.5" fill="#ffc94d"/><path d="M162 114l11-11 7 7 6-6 12 10z" fill="#4fbf9f"/>
</g>
<path d="M94 130A86 17 0 0 0 266 130L250 246Q248 262 231 262H129Q112 262 110 246Z" fill="var(--pail)"/>
<path d="M235 144Q252 138 266 130L250 246Q248 262 231 262H212Q229 262 231 246Z" fill="var(--shade)" opacity=".45"/>
<path d="M94 130A86 17 0 0 0 266 130" fill="none" stroke="var(--rim)" stroke-width="7" stroke-linecap="round"/>
<circle class="eye" cx="153" cy="190" r="6.5" fill="var(--face)"/><circle class="eye" cx="207" cy="190" r="6.5" fill="var(--face)"/>
<path d="M168 204Q180 217 192 204" fill="none" stroke="var(--face)" stroke-width="4" stroke-linecap="round"/>
<ellipse cx="138" cy="206" rx="8" ry="5" fill="#ff7d6b" opacity=".45"/><ellipse cx="222" cy="206" rx="8" ry="5" fill="#ff7d6b" opacity=".45"/>
</g>
</svg>
<h1>There’s more in here than it looks</h1>
<p>This bucket is full of files, it just doesn’t list them. Use a file’s own link to open it.</p>
</x-ready-page>
