export function initNavigation() {
    const header = document.querySelector('[data-site-header]')
    const toggle = document.querySelector('[data-nav-toggle]')
    const menu = document.querySelector('[data-mobile-menu]')
    const body = document.body

    const setScrolled = () => {
        if (!header) {
            return
        }
        header.classList.toggle('is-scrolled', window.scrollY > 24)
    }

    setScrolled()
    window.addEventListener('scroll', setScrolled, { passive: true })

    if (!toggle || !menu) {
        return
    }

    const focusable = () =>
        Array.from(
            menu.querySelectorAll(
                'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])',
            ),
        )

    const open = () => {
        body.classList.add('nav-open')
        toggle.setAttribute('aria-expanded', 'true')
        menu.setAttribute('aria-hidden', 'false')
        window.setTimeout(() => focusable()[0]?.focus(), 240)
    }

    const close = (returnFocus = true) => {
        body.classList.remove('nav-open')
        toggle.setAttribute('aria-expanded', 'false')
        menu.setAttribute('aria-hidden', 'true')
        if (returnFocus) {
            toggle.focus()
        }
    }

    toggle.addEventListener('click', () => {
        if (body.classList.contains('nav-open')) {
            close()
        } else {
            open()
        }
    })

    menu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => close(false))
    })

    document.addEventListener('keydown', (event) => {
        if (!body.classList.contains('nav-open')) {
            return
        }

        if (event.key === 'Escape') {
            close()
            return
        }

        if (event.key !== 'Tab') {
            return
        }

        const elements = focusable()
        if (!elements.length) {
            return
        }

        const first = elements[0]
        const last = elements[elements.length - 1]

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault()
            last.focus()
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault()
            first.focus()
        }
    })

    window.addEventListener('resize', () => {
        if (window.innerWidth > 1024 && body.classList.contains('nav-open')) {
            close(false)
        }
    })
}
