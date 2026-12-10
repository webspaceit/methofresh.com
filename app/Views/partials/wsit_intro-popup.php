<?php
/**
 * Storefront intro popup (announcement type).
 *
 * One image or one video with a short title, text and an optional button.
 * Dashboard → Settings → Intro popup controls it. Shown once after load,
 * skipped for `repeat_days` after the visitor closes it. The markup and CSS
 * are self-contained: the compiled Tailwind build only carries the classes
 * some template already used.
 */
$intro = intro_popup_config();
if (!$intro['enabled']) {
    return;
}
?>
<style>
#mf-intro {
    position: fixed; inset: 0; z-index: 200;
    display: flex; align-items: center; justify-content: center;
    padding: 1rem; opacity: 0; visibility: hidden;
    transition: opacity .28s ease, visibility 0s linear .28s;
}
#mf-intro.is-open { opacity: 1; visibility: visible; transition: opacity .28s ease, visibility 0s; }
#mf-intro[hidden] { display: none !important; }
.mf-intro__backdrop {
    position: absolute; inset: 0;
    background: rgba(12, 16, 13, .62);
    -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px);
}
.mf-intro__card {
    position: relative; z-index: 1;
    display: flex; flex-direction: column;
    width: min(100%, 30rem); max-height: calc(100dvh - 2rem);
    background: #ffffff; color: #142e1c;
    border-radius: 1.25rem; overflow: hidden;
    box-shadow: 0 40px 90px -20px rgba(6, 14, 9, .55), 0 6px 18px rgba(6, 14, 9, .18);
    transform: translateY(18px) scale(.97);
    transition: transform .32s cubic-bezier(.22, .61, .36, 1);
}
#mf-intro.is-open .mf-intro__card { transform: none; }
.mf-intro__media { position: relative; background: #0f1a12; }
.mf-intro__media img,
.mf-intro__media video {
    display: block; width: 100%; height: auto;
    max-height: min(58vh, 26rem); object-fit: cover;
    background: #0f1a12;
}
.mf-intro__badge {
    position: absolute; left: .9rem; top: .9rem;
    display: inline-flex; align-items: center; gap: .35rem;
    padding: .3rem .65rem; border-radius: 999px;
    background: rgba(255, 255, 255, .92); color: #142e1c;
    font-size: .68rem; font-weight: 800; letter-spacing: .04em;
    text-transform: uppercase;
    box-shadow: 0 2px 8px rgba(0, 0, 0, .18);
}
.mf-intro__badge::before {
    content: ""; width: .42rem; height: .42rem; border-radius: 999px;
    background: #f59e0b;
}
.mf-intro__close {
    position: absolute; right: .75rem; top: .75rem; z-index: 2;
    display: flex; align-items: center; justify-content: center;
    width: 2.1rem; height: 2.1rem; border: 0; border-radius: 999px;
    background: rgba(17, 24, 19, .55); color: #ffffff;
    font-size: 1.25rem; line-height: 1; cursor: pointer;
    -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px);
    transition: background .2s ease, transform .2s ease;
}
.mf-intro__close:hover { background: rgba(17, 24, 19, .8); transform: scale(1.05); }
.mf-intro__close:focus-visible { outline: 2px solid #fbbf24; outline-offset: 2px; }
.mf-intro__body {
    display: flex; flex-direction: column; gap: .55rem;
    padding: 1.15rem 1.3rem 1.35rem;
    overflow-y: auto;
}
.mf-intro__eyebrow {
    margin: 0; font-size: .68rem; font-weight: 800;
    letter-spacing: .12em; text-transform: uppercase; color: #b45309;
}
.mf-intro__title {
    margin: 0; font-size: 1.22rem; line-height: 1.3; font-weight: 800;
    letter-spacing: -.01em; color: #142e1c;
}
.mf-intro__text {
    margin: 0; font-size: .875rem; line-height: 1.6; color: #57534e;
    white-space: pre-line;
}
.mf-intro__cta {
    display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
    margin-top: .55rem; padding: .8rem 1.1rem;
    border-radius: .8rem; background: #142e1c; color: #ffffff;
    font: inherit; font-size: .875rem; font-weight: 700; text-align: center;
    text-decoration: none; transition: background .2s ease;
}
.mf-intro__cta:hover { background: #1d4230; }
.mf-intro__cta:focus-visible { outline: 2px solid #fbbf24; outline-offset: 2px; }
body.mf-intro-open { overflow: hidden; }
@media (max-width: 420px) {
    .mf-intro__card { border-radius: 1rem; }
    .mf-intro__body { padding: 1rem 1.05rem 1.15rem; }
    .mf-intro__title { font-size: 1.1rem; }
}
@media (prefers-reduced-motion: reduce) {
    #mf-intro, .mf-intro__card { transition: none; }
}
</style>

<div id="mf-intro" hidden role="dialog" aria-modal="true"
     aria-labelledby="mf-intro-title" aria-label="<?= e(trans('site_name')) ?>">
    <div class="mf-intro__backdrop" data-mf-intro-close></div>
    <div class="mf-intro__card">
        <button type="button" class="mf-intro__close" data-mf-intro-close
                aria-label="<?= e(trans('close')) ?>" title="<?= e(trans('close')) ?>">&times;</button>

        <div class="mf-intro__media">
            <span class="mf-intro__badge"><?= e(trans('site_name')) ?></span>
            <?php if ($intro['type'] === 'video'): ?>
            <video src="<?= e($intro['video_url']) ?>" muted loop playsinline autoplay
                   preload="metadata" disablepictureinpicture
                   <?php if ($intro['image_url'] !== ''): ?>poster="<?= e($intro['image_url']) ?>"<?php endif; ?>
                   data-mf-intro-video></video>
            <?php else: ?>
            <img src="<?= e($intro['image_url']) ?>" alt="" loading="eager" decoding="async">
            <?php endif; ?>
        </div>

        <div class="mf-intro__body">
            <p class="mf-intro__eyebrow"><?= e(trans('site_name')) ?></p>
            <?php if ($intro['title'] !== ''): ?>
            <h2 class="mf-intro__title" id="mf-intro-title"><?= e($intro['title']) ?></h2>
            <?php endif; ?>
            <?php if ($intro['text'] !== ''): ?>
            <p class="mf-intro__text"><?= e($intro['text']) ?></p>
            <?php endif; ?>
            <?php if ($intro['cta_label'] !== '' && $intro['cta_url'] !== ''): ?>
            <a class="mf-intro__cta" href="<?= e($intro['cta_url']) ?>"><?= e($intro['cta_label']) ?></a>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var cfg = {
        delay: <?= (int)$intro['delay'] ?>,
        repeatDays: <?= (int)$intro['repeat_days'] ?>
    };
    var box = document.getElementById('mf-intro');
    if (!box) { return; }
    var video = box.querySelector('[data-mf-intro-video]');
    var storageKey = 'mfIntroSeen';
    var lastFocus = null;

    if (cfg.repeatDays > 0) {
        try {
            var seen = parseInt(window.localStorage.getItem(storageKey), 10);
            if (seen && Date.now() - seen < cfg.repeatDays * 86400000) { return; }
        } catch (e) { /* private mode: always show */ }
    }

    function show() {
        lastFocus = document.activeElement;
        box.hidden = false;
        window.requestAnimationFrame(function () { box.classList.add('is-open'); });
        document.body.classList.add('mf-intro-open');
        if (video) {
            video.play().catch(function () {});
        }
        var close = box.querySelector('.mf-intro__close');
        if (close) { close.focus({ preventScroll: true }); }
    }

    function close() {
        box.classList.remove('is-open');
        document.body.classList.remove('mf-intro-open');
        if (video) { video.pause(); }
        try { window.localStorage.setItem(storageKey, String(Date.now())); } catch (e) {}
        window.setTimeout(function () { box.hidden = true; }, 280);
        if (lastFocus && typeof lastFocus.focus === 'function') {
            lastFocus.focus({ preventScroll: true });
        }
    }

    box.querySelectorAll('[data-mf-intro-close]').forEach(function (el) {
        el.addEventListener('click', close);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !box.hidden) { close(); }
    });

    window.setTimeout(show, Math.max(0, cfg.delay) * 1000);
})();
</script>
