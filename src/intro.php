<?php
// انیمیشن ورود به سایت: لوگو کشیده می‌شه، بعد می‌ره داخل لوگوی هدر و سایت نمایش داده می‌شه
// فقط یک بار برای هر بار باز کردن مرورگر (sessionStorage) نشون داده می‌شه؛ با کلیک هم می‌شه ردش کرد
?>
<noscript><style>#vt-intro { display: none !important; }</style></noscript>

<style>
    #vt-intro {
        position: fixed;
        inset: 0;
        z-index: 99999;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #fff;
        cursor: pointer;
        transition: background-color .7s ease;
    }

    #vt-intro.is-flying {
        background-color: rgba(255, 255, 255, 0);
        pointer-events: none;
    }

    #vt-intro-logo {
        width: min(78vw, 440px);
        will-change: transform;
    }

    #vt-intro-logo svg {
        display: block;
        width: 100%;
        height: auto;
        overflow: visible;
    }

    /* هر حرف با تأخیر کم بعد از حرف قبلی کشیده می‌شه */
    .vt-p {
        stroke-dasharray: 1;
        stroke-dashoffset: 1;
        animation: vt-draw .7s cubic-bezier(.65, 0, .35, 1) forwards;
        animation-delay: calc(var(--i) * .1s + .2s);
    }

    @keyframes vt-draw {
        to { stroke-dashoffset: 0; }
    }

    /* وقتی کاربر کلیک کنه، حروف فوری کامل می‌شن */
    #vt-intro.vt-skip .vt-p {
        animation: none;
        stroke-dashoffset: 0;
    }

    /* تا وقتی انیمیشن در حال اجراست، لوگوی هدر دیده نمی‌شه (لوگوی انیمیشن جاش می‌شینه) */
    html.vt-intro-on {
        overflow: hidden;
    }

    html.vt-intro-on .header .logo img {
        visibility: hidden;
    }
</style>

<div id="vt-intro" aria-hidden="true">
    <div id="vt-intro-logo">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -12 258 48" fill="none" stroke-width="5.5" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Varto Game">
        <g stroke="#0f172a">
            <path class="vt-p" style="--i:0" pathLength="1" transform="translate(0,0)" d="M0,0 L10,20 L20,0"/>
            <path class="vt-p" style="--i:1" pathLength="1" transform="translate(28,0)" d="M20,0 V20 M20,10 A10,10 0 1 0 20,10.01"/>
            <path class="vt-p" style="--i:2" pathLength="1" transform="translate(56,0)" d="M0,0 V20 M0,10 A10,10 0 0 1 10,0"/>
            <path class="vt-p" style="--i:3" pathLength="1" transform="translate(74,0)" d="M6,-8 V20 M0,0 H14"/>
            <path class="vt-p" style="--i:4" pathLength="1" transform="translate(96,0)" d="M10,0 A10,10 0 1 0 10,20 A10,10 0 1 0 10,0"/>
        </g>
        <g stroke="#2563eb">
            <path class="vt-p" style="--i:5" pathLength="1" transform="translate(138,0)" d="M20,0 V20 A10,10 0 0 1 10,30 H6 M10,0 A10,10 0 1 0 10,20 A10,10 0 1 0 10,0"/>
            <path class="vt-p" style="--i:6" pathLength="1" transform="translate(166,0)" d="M20,0 V20 M20,10 A10,10 0 1 0 20,10.01"/>
            <path class="vt-p" style="--i:7" pathLength="1" transform="translate(194,0)" d="M0,0 V20 M0,10 A7,10 0 0 1 14,10 V20 M14,10 A7,10 0 0 1 28,10 V20"/>
            <path class="vt-p" style="--i:8" pathLength="1" transform="translate(230,0)" d="M0,10 H20 A10,10 0 1 0 17.07,17.07"/>
        </g>
    </svg>
    </div>
</div>

<script>
(function () {
    var el = document.getElementById('vt-intro');
    if (!el) return;

    // قبلاً دیده شده، یا کاربر کاهش حرکت رو توی سیستمش روشن کرده: بدون انیمیشن
    var seen = false;
    try { seen = sessionStorage.getItem('vt_intro_seen') === '1'; } catch (e) {}
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // برای تست: آدرس صفحه‌ی اصلی رو با ?intro=1 باز کن تا انیمیشن همیشه نشون داده بشه
    var force = /[?&]intro=1/.test(location.search);

    if (!force && (seen || reduce)) {
        el.parentNode.removeChild(el);
        return;
    }

    var root = document.documentElement;
    var logo = document.getElementById('vt-intro-logo');
    var paths = el.querySelectorAll('.vt-p');
    var last = paths[paths.length - 1];
    var started = false;
    var finished = false;

    root.classList.add('vt-intro-on');
    try { window.scrollTo(0, 0); } catch (e) {}

    function finish() {
        if (finished) return;
        finished = true;
        root.classList.remove('vt-intro-on');
        if (el.parentNode) el.parentNode.removeChild(el);
        try { sessionStorage.setItem('vt_intro_seen', '1'); } catch (e) {}
    }

    // لوگوی وسط صفحه رو به اندازه و جای لوگوی هدر می‌بره
    function fly() {
        if (started) return;
        started = true;

        var target = document.querySelector('.header .logo img');
        var b = target ? target.getBoundingClientRect() : null;

        if (b && b.width > 10) {
            var a = logo.getBoundingClientRect();
            var s = b.width / a.width;
            var dx = (b.left + b.width / 2) - (a.left + a.width / 2);
            var dy = (b.top + b.height / 2) - (a.top + a.height / 2);
            logo.style.transition = 'transform .9s cubic-bezier(.7, 0, .2, 1)';
            logo.style.transform = 'translate(' + dx + 'px,' + dy + 'px) scale(' + s + ')';
        } else {
            logo.style.transition = 'opacity .6s ease';
            logo.style.opacity = '0';
        }

        el.classList.add('is-flying');
        setTimeout(finish, 1000);
    }

    // صبر می‌کنه تا هدر ساخته شده باشه (نه تا لود همه‌ی عکس‌ها)
    function flyWhenReady() {
        if (document.readyState !== 'loading') {
            fly();
        } else {
            document.addEventListener('DOMContentLoaded', fly);
        }
    }

    if (last) {
        last.addEventListener('animationend', function () {
            setTimeout(flyWhenReady, 350);
        });
    }

    // کلیک (یا Esc): رد کردن انیمیشن
    el.addEventListener('click', function () {
        el.classList.add('vt-skip');
        flyWhenReady();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            el.classList.add('vt-skip');
            flyWhenReady();
        }
    });

    // اگه به هر دلیلی انیمیشن گیر کرد، سایت نباید پشت صفحه‌ی ورود بمونه
    setTimeout(flyWhenReady, 4500);
    setTimeout(finish, 8000);
})();
</script>
