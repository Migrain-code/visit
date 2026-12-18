{{--
    Hero sol paneli (masaüstü): "Yayla yolu" manzarası. Güneş hafifçe nefes alır, bulut çizgileri
    kayar, yol akar ve sarı nokta yoldan tepedeki eve çıkar. Telefonda gizli (orada fotoğraf var).
    Hareket azaltma tercihinde hepsi durur (_theme.scss .scene-*). Yolun uzunluğu 452,3 birim:
    sarı noktanın çizgi deseni buna göre (Safari pathLength'i her zaman uygulamıyor).
--}}
<svg class="hero-scene" aria-hidden="true" focusable="false" viewBox="0 0 636 580" preserveAspectRatio="xMaxYMid slice">
    <circle class="scene-glow" cx="548" cy="122" r="74" fill="#ffc530" opacity=".14"/>
    <circle cx="548" cy="122" r="34" fill="#ffc530"/>
    <g class="scene-drift">
        <path d="M-20 300 C40 286 80 296 120 290" fill="none" stroke="#fff" stroke-opacity=".1" stroke-width="2" stroke-linecap="round"/>
        <path d="M430 196 C470 186 500 192 540 186 C570 182 600 186 640 180" fill="none" stroke="#fff" stroke-opacity=".14" stroke-width="2" stroke-linecap="round"/>
    </g>
    <path d="M0 470 C80 440 150 404 230 412 C300 420 344 362 420 332 C480 308 520 252 580 238 C608 232 626 234 640 240 V580 H0 Z" fill="#fff" fill-opacity=".045"/>
    <path d="M0 524 C90 504 170 474 262 484 C352 494 404 444 472 424 C540 404 592 384 640 374 V580 H0 Z" fill="#fff" fill-opacity=".055"/>
    <path d="M566 232 V218 L578 207 L590 218 V232 Z" fill="#fff" fill-opacity=".9"/>
    <path d="M470 584 C470 540 562 522 558 472 C554 424 474 412 494 362 C512 318 584 320 582 272 C581 252 579 244 578 236" fill="none" stroke="#fff" stroke-opacity=".08" stroke-width="22" stroke-linecap="round"/>
    <path class="scene-flow" d="M470 584 C470 540 562 522 558 472 C554 424 474 412 494 362 C512 318 584 320 582 272 C581 252 579 244 578 236" fill="none" stroke="#fff" stroke-opacity=".6" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="10 12"/>
    <path class="scene-car" d="M470 584 C470 540 562 522 558 472 C554 424 474 412 494 362 C512 318 584 320 582 272 C581 252 579 244 578 236" fill="none" stroke="#ffc530" stroke-width="11" stroke-linecap="round" stroke-dasharray="0.5 452" stroke-dashoffset="-300"/>
</svg>
