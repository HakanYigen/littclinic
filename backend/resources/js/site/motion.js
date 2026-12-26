import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'
import Lenis from 'lenis'

gsap.registerPlugin(ScrollTrigger)

const prefersReducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches

const triggers = []
let lenis = null

function initSmoothScroll() {
    if (prefersReducedMotion()) {
        return
    }

    lenis = new Lenis({
        lerp: 0.09,
        smoothWheel: true,
        wheelMultiplier: 0.95,
        touchMultiplier: 1.4,
    })

    lenis.on('scroll', ScrollTrigger.update)

    gsap.ticker.add((time) => {
        lenis.raf(time * 1000)
    })

    gsap.ticker.lagSmoothing(0)
}

function initAnchorLinks() {
    document.querySelectorAll('a[href^="#"]').forEach((anchor) => {
        anchor.addEventListener('click', (event) => {
            const href = anchor.getAttribute('href')
            if (!href || href.length < 2) {
                return
            }

            const target = document.querySelector(href)
            if (!target) {
                return
            }

            event.preventDefault()

            if (lenis) {
                lenis.scrollTo(target, { offset: -84, duration: 1.2 })
            } else {
                target.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' })
            }
        })
    })
}

function initHeroTimeline() {
    const hero = document.querySelector('[data-hero]')
    if (!hero) {
        return
    }

    const titleLines = hero.querySelectorAll('[data-hero-line]')
    const kicker = hero.querySelector('[data-hero-kicker]')
    const sub = hero.querySelector('[data-hero-sub]')
    const actions = hero.querySelectorAll('[data-hero-action]')
    const meta = hero.querySelectorAll('[data-hero-meta] > div')
    const visual = hero.querySelector('[data-hero-visual]')

    const timeline = gsap.timeline({ defaults: { ease: 'power3.out' } })

    if (kicker) {
        timeline.from(kicker, { y: 18, opacity: 0, duration: 0.7 }, 0.05)
    }

    if (titleLines.length) {
        timeline.from(titleLines, { yPercent: 112, duration: 1.2, stagger: 0.12, ease: 'power4.out' }, 0.15)
    }

    if (sub) {
        timeline.from(sub, { y: 22, opacity: 0, duration: 0.8 }, 0.65)
    }

    if (actions.length) {
        timeline.from(actions, { y: 18, opacity: 0, duration: 0.7, stagger: 0.08 }, 0.8)
    }

    if (meta.length) {
        timeline.from(meta, { y: 16, opacity: 0, duration: 0.6, stagger: 0.08 }, 0.95)
    }

    if (visual) {
        timeline.from(visual, { opacity: 0, scale: 0.94, duration: 1.2 }, 0.25)
    }
}

function initScrollReveals() {
    const reveals = gsap.utils.toArray('[data-reveal]')

    document.querySelectorAll('[data-stagger]').forEach((group) => {
        group.querySelectorAll('[data-reveal]').forEach((item, index) => {
            item.dataset.revealDelay = String(index * 0.06)
        })
    })

    reveals.forEach((element) => {
        gsap.set(element, { opacity: 0, y: 28 })
    })

    reveals.forEach((element) => {
        const delay = Number(element.dataset.revealDelay ?? 0)
        gsap.to(element, {
            opacity: 1,
            y: 0,
            duration: 0.9,
            delay,
            ease: 'power3.out',
            clearProps: 'transform',
            scrollTrigger: {
                trigger: element,
                start: 'top 90%',
                once: true,
            },
        })
    })

    const clips = gsap.utils.toArray('[data-clip]')
    clips.forEach((element) => {
        gsap.set(element, { clipPath: 'inset(0 0 100% 0)' })
        gsap.to(element, {
            clipPath: 'inset(0 0 0% 0)',
            duration: 1.1,
            ease: 'power3.inOut',
            scrollTrigger: {
                trigger: element,
                start: 'top 88%',
                once: true,
            },
        })
    })

    const lines = gsap.utils.toArray('[data-line]')
    lines.forEach((element) => {
        const spans = element.querySelectorAll(':scope > .line-mask > span')
        if (!spans.length) {
            return
        }

        gsap.set(spans, { yPercent: 110 })
        gsap.to(spans, {
            yPercent: 0,
            duration: 1,
            ease: 'power3.out',
            stagger: 0.08,
            scrollTrigger: {
                trigger: element,
                start: 'top 90%',
                once: true,
            },
        })
    })
}

function initCounters() {
    document.querySelectorAll('[data-count]').forEach((element) => {
        const target = Number(element.dataset.count ?? 0)
        if (!Number.isFinite(target)) {
            return
        }

        const suffix = element.dataset.countSuffix ?? ''
        const state = { value: 0 }

        gsap.to(state, {
            value: target,
            duration: 1.4,
            ease: 'power2.out',
            onUpdate: () => {
                element.textContent = `${Math.round(state.value).toLocaleString('tr-TR')}${suffix}`
            },
            scrollTrigger: {
                trigger: element,
                start: 'top 92%',
                once: true,
            },
        })
    })
}

function initParallax() {
    if (prefersReducedMotion() || window.innerWidth < 900) {
        return
    }

    document.querySelectorAll('[data-parallax]').forEach((element) => {
        const speed = Number(element.dataset.parallax ?? 12)
        gsap.to(element, {
            y: speed,
            ease: 'none',
            scrollTrigger: {
                trigger: element,
                start: 'top bottom',
                end: 'bottom top',
                scrub: true,
            },
        })
    })
}

function initSectionTone() {
    document.querySelectorAll('[data-tone]').forEach((section) => {
        const trigger = ScrollTrigger.create({
            trigger: section,
            start: 'top 55%',
            end: 'bottom 45%',
            onToggle: (self) => {
                if (self.isActive) {
                    document.body.dataset.tone = section.dataset.tone
                }
            },
        })
        triggers.push(trigger)
    })
}

function initProgress() {
    const bar = document.querySelector('[data-progress]')
    if (!bar) {
        return
    }

    gsap.to(bar, {
        scaleX: 1,
        ease: 'none',
        scrollTrigger: {
            start: 0,
            end: 'max',
            scrub: 0.3,
        },
    })
}

function cleanup() {
    triggers.forEach((trigger) => trigger.kill())
    triggers.length = 0
    ScrollTrigger.getAll().forEach((trigger) => trigger.kill())
    lenis?.destroy()
    lenis = null
    gsap.ticker.lagSmoothing(500, 33)
}

export function initMotion() {
    if (prefersReducedMotion()) {
        document.documentElement.classList.add('motion-reduced')
        return cleanup
    }

    document.documentElement.classList.add('motion-ready')

    initSmoothScroll()
    initAnchorLinks()
    initHeroTimeline()
    initScrollReveals()
    initCounters()
    initParallax()
    initSectionTone()
    initProgress()

    window.addEventListener('load', () => ScrollTrigger.refresh(), { once: true })
    window.addEventListener('pagehide', cleanup, { once: true })

    return cleanup
}
