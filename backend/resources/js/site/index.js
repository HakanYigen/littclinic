import { initMotion } from './motion'
import { initNavigation } from './navigation'
import { initHeroScene } from './hero-scene'

const start = () => {
    initNavigation()
    initMotion()
    initHeroScene()
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true })
} else {
    start()
}
