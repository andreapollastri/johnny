<x-ready-page :$theme title="Not found">
<x-slot:style>
.pail { transform-origin: 128px 262px; animation: rock 6s infinite ease-in-out; }
.look { animation: look 9s infinite ease-in-out; }
.moth { animation: fly 9s infinite ease-in-out; }
.flap { transform-box: fill-box; animation: flap .16s infinite alternate ease-in-out; }
.flap.left { transform-origin: 100% 60%; }
.flap.right { transform-origin: 0 60%; }
.dust { animation: dust 9s infinite; }
.code { margin: 0 auto .35rem; text-indent: .14em; font-size: .875rem; font-weight: 600; letter-spacing: .14em; }
a { display: inline-block; margin-top: 1.5rem; padding: .5rem 1.15rem; color: var(--bg); font-weight: 600; text-decoration: none; background: var(--ink); border-radius: 99px; }
a:focus-visible { outline: 3px solid var(--pail); outline-offset: 3px; }
[hidden] { display: none; }
@keyframes rock { 0%, 100% { transform: rotate(-1.5deg); } 50% { transform: rotate(1.5deg); } }
@keyframes fly { 0%, 100% { transform: translate(222px, 176px) rotate(20deg) scale(.7); } 18% { transform: translate(262px, 128px) rotate(-12deg); } 34% { transform: translate(312px, 146px) rotate(24deg); } 52% { transform: translate(296px, 74px) rotate(-18deg); } 70% { transform: translate(236px, 58px) rotate(-30deg); } 86% { transform: translate(262px, 116px) rotate(16deg); } }
@keyframes look { 0%, 100% { transform: translate(3px, 1px); } 18% { transform: translate(5px, -2px); } 34% { transform: translate(6px, -1px); } 52% { transform: translate(5px, -5px); } 70% { transform: translate(3px, -6px); } 86% { transform: translate(5px, -3px); } }
@keyframes flap { from { transform: none; } to { transform: scaleX(.35); } }
@keyframes dust { 0%, 8%, 60%, 100% { opacity: 0; } 25% { opacity: .55; } }
@media (prefers-reduced-motion: reduce) { .moth { transform: translate(282px, 104px) rotate(-14deg); } .dust { opacity: .4; } }
</x-slot>
<svg viewBox="0 0 360 280" aria-hidden="true">
<ellipse cx="150" cy="263" rx="118" ry="9" fill="var(--ground)"/>
<path class="dust" d="M214 190C236 176 236 148 258 142S300 160 306 134" fill="none" stroke="var(--moth)" stroke-width="3" stroke-linecap="round" stroke-dasharray="0 10"/>
<g class="pail">
<g transform="translate(276 -17) rotate(82)">
<path d="M98 130C98 40 262 40 262 130" fill="none" stroke="var(--metal)" stroke-width="6" stroke-linecap="round"/>
<ellipse cx="180" cy="130" rx="86" ry="17" fill="var(--inside)"/>
<path d="M94 130A86 17 0 0 0 266 130L250 246Q248 262 231 262H129Q112 262 110 246Z" fill="var(--pail)"/>
<path d="M235 144Q252 138 266 130L250 246Q248 262 231 262H212Q229 262 231 246Z" fill="var(--shade)" opacity=".45"/>
<path d="M94 130A86 17 0 0 0 266 130" fill="none" stroke="var(--rim)" stroke-width="7" stroke-linecap="round"/>
</g>
<g class="look"><circle class="eye" cx="84" cy="180" r="6.5" fill="var(--face)"/><circle class="eye" cx="134" cy="180" r="6.5" fill="var(--face)"/></g>
<path d="M99 205Q109 196 119 205" fill="none" stroke="var(--face)" stroke-width="4" stroke-linecap="round"/>
<ellipse cx="72" cy="196" rx="8" ry="5" fill="#ff7d6b" opacity=".45"/><ellipse cx="146" cy="196" rx="8" ry="5" fill="#ff7d6b" opacity=".45"/>
</g>
<g class="moth">
<path class="flap left" d="M0 0C-8-16-26-16-24-2-23 6-10 8 0 3-8 8-14 14-8 18-3 20 0 12 0 6Z" fill="var(--moth)"/>
<path class="flap right" d="M0 0C8-16 26-16 24-2 23 6 10 8 0 3 8 8 14 14 8 18 3 20 0 12 0 6Z" fill="var(--moth)"/>
<path d="M0-6V13M0-6C-1-11-4-14-7-15M0-6C1-11 4-14 7-15" fill="none" stroke="var(--ink)" stroke-width="2.5" stroke-linecap="round"/>
</g>
</svg>
<p class="code">404</p>
<h1>Nothing in here</h1>
<p><span id="name">What you’re looking for</span> isn’t in this bucket. Check the address, capital letters included, or ask whoever sent you the link.</p>
<a id="back" href="#" hidden>Go back</a>
<script>
(function () {
var back = document.getElementById('back'), name = '';
if (!/^http/.test(location.protocol)) return;
try { name = decodeURIComponent(location.pathname.split('/').pop()); } catch (e) {}
if (name) {
var bold = document.createElement('b');
bold.textContent = name.length > 80 ? name.slice(0, 77) + '…' : name;
document.getElementById('name').replaceChildren(bold);
}
if (history.length > 1) {
back.hidden = false;
back.onclick = function () { history.back(); return false; };
}
})();
</script>
</x-ready-page>
