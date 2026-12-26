/**
 * LittClinic hero — organik, yarı saydam formlar.
 * Three.js yalnızca ihtiyaç anında yüklenir (code splitting); WebGL yoksa
 * CSS fallback devreye girer. Sahne görünür değilken render döngüsü durur.
 */
export function initHeroScene() {
    const canvas = document.querySelector('[data-hero-canvas]')
    const host = document.querySelector('[data-hero-visual]')

    if (!canvas || !host) {
        return
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const supportsWebGL = (() => {
        try {
            const probe = document.createElement('canvas')
            return Boolean(
                window.WebGLRenderingContext &&
                    (probe.getContext('webgl2') || probe.getContext('webgl')),
            )
        } catch {
            return false
        }
    })()

    const isMobile = window.matchMedia('(max-width: 900px)').matches

    // Mobilde ve WebGL olmayan cihazlarda hafif CSS fallback kullanılır.
    if (reducedMotion || !supportsWebGL || isMobile) {
        document.documentElement.classList.add('no-webgl')
        return
    }

    // Three.js yalnızca sayfa yüklendikten sonra, boşta kalan zamanda indirilir.
    const startScene = () => import('three')
        .then((THREE) => {
            const renderer = new THREE.WebGLRenderer({
                canvas,
                alpha: true,
                antialias: true,
                powerPreference: 'high-performance',
            })

            const maxDpr = isMobile ? 1.3 : 1.6
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, maxDpr))
            renderer.setSize(host.clientWidth, host.clientHeight, false)
            renderer.setClearColor(0x000000, 0)
            renderer.toneMapping = THREE.ACESFilmicToneMapping
            renderer.toneMappingExposure = 1.05

            const scene = new THREE.Scene()
            const camera = new THREE.PerspectiveCamera(
                38,
                host.clientWidth / host.clientHeight,
                0.1,
                60,
            )
            camera.position.set(0, 0, 8.2)

            const world = new THREE.Group()
            scene.add(world)

            const ambient = new THREE.AmbientLight(0xf7f3ea, 1.6)
            scene.add(ambient)

            const key = new THREE.DirectionalLight(0xfff3d8, 2.4)
            key.position.set(4, 5, 6)
            scene.add(key)

            const rim = new THREE.DirectionalLight(0x1e9c8c, 2.2)
            rim.position.set(-5, -1, -3)
            scene.add(rim)

            const fill = new THREE.PointLight(0xd9eb8f, 22, 18, 2)
            fill.position.set(-2, 3, 4)
            scene.add(fill)

            const materials = [
                new THREE.MeshPhysicalMaterial({
                    color: 0x1e9c8c,
                    roughness: 0.22,
                    metalness: 0.05,
                    transparent: true,
                    opacity: 0.55,
                    clearcoat: 1,
                    clearcoatRoughness: 0.28,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                }),
                new THREE.MeshPhysicalMaterial({
                    color: 0xd9eb8f,
                    roughness: 0.35,
                    metalness: 0.02,
                    transparent: true,
                    opacity: 0.42,
                    clearcoat: 0.7,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                }),
                new THREE.MeshPhysicalMaterial({
                    color: 0xcfe8e2,
                    roughness: 0.16,
                    metalness: 0.08,
                    transparent: true,
                    opacity: 0.5,
                    clearcoat: 1,
                    clearcoatRoughness: 0.2,
                    side: THREE.DoubleSide,
                    depthWrite: false,
                }),
            ]

            const geometrySegments = isMobile ? 2 : 3
            const forms = []

            const createForm = (radius, detail, material, position, scale) => {
                const geometry = new THREE.IcosahedronGeometry(
                    radius,
                    Math.max(1, detail * geometrySegments),
                )
                const mesh = new THREE.Mesh(geometry, material)
                mesh.position.set(...position)
                mesh.scale.set(...scale)
                world.add(mesh)
                forms.push({
                    mesh,
                    base: new THREE.Vector3(...position),
                    seed: Math.random() * Math.PI * 2,
                    speed: 0.25 + Math.random() * 0.35,
                })
                return mesh
            }

            createForm(1.72, 4, materials[0], [0.35, 0.15, 0], [1, 1.08, 1])
            createForm(1.02, 3, materials[1], [-1.42, -0.95, 0.9], [1, 0.86, 1])
            createForm(0.62, 3, materials[2], [1.62, 1.28, -0.4], [1, 1, 1])
            createForm(0.4, 2, materials[1], [-1.5, 1.42, -0.6], [1, 1, 1])

            const ringGeometry = new THREE.TorusGeometry(2.42, 0.006, 8, 160)
            const ringMaterial = new THREE.MeshBasicMaterial({
                color: 0x102a22,
                transparent: true,
                opacity: 0.18,
            })
            const ring = new THREE.Mesh(ringGeometry, ringMaterial)
            ring.rotation.set(1.18, 0.2, 0.3)
            world.add(ring)

            const particleCount = isMobile ? 180 : 480
            const positions = new Float32Array(particleCount * 3)
            const seeds = new Float32Array(particleCount)

            for (let index = 0; index < particleCount; index += 1) {
                const radius = 2.2 + Math.random() * 2.6
                const theta = Math.random() * Math.PI * 2
                const phi = Math.acos(2 * Math.random() - 1)

                positions[index * 3] = radius * Math.sin(phi) * Math.cos(theta)
                positions[index * 3 + 1] = radius * Math.cos(phi) * 0.85
                positions[index * 3 + 2] = radius * Math.sin(phi) * Math.sin(theta) * 0.7
                seeds[index] = Math.random() * Math.PI * 2
            }

            const particleGeometry = new THREE.BufferGeometry()
            particleGeometry.setAttribute(
                'position',
                new THREE.BufferAttribute(positions, 3),
            )

            const particleMaterial = new THREE.PointsMaterial({
                color: 0x0f766e,
                size: isMobile ? 0.035 : 0.026,
                transparent: true,
                opacity: 0.55,
                depthWrite: false,
                sizeAttenuation: true,
            })

            const particles = new THREE.Points(particleGeometry, particleMaterial)
            world.add(particles)

            const pointer = { x: 0, y: 0 }
            const target = { x: 0, y: 0 }
            let active = true
            let frame = 0
            const clock = new THREE.Clock()

            const onPointerMove = (event) => {
                const bounds = host.getBoundingClientRect()
                target.x = ((event.clientX - bounds.left) / bounds.width - 0.5) * 2
                target.y = ((event.clientY - bounds.top) / bounds.height - 0.5) * 2
            }

            const onPointerLeave = () => {
                target.x = 0
                target.y = 0
            }

            host.addEventListener('pointermove', onPointerMove)
            host.addEventListener('pointerleave', onPointerLeave)

            const resize = () => {
                const width = host.clientWidth
                const height = host.clientHeight
                renderer.setSize(width, height, false)
                camera.aspect = width / height
                camera.updateProjectionMatrix()
            }

            const resizeObserver = new ResizeObserver(resize)
            resizeObserver.observe(host)

            const visibilityObserver = new IntersectionObserver(
                (entries) => {
                    active = entries[0]?.isIntersecting ?? false
                },
                { threshold: 0.05 },
            )
            visibilityObserver.observe(host)

            const onVisibilityChange = () => {
                if (document.hidden) {
                    active = false
                } else {
                    visibilityObserver.takeRecords()
                }
            }
            document.addEventListener('visibilitychange', onVisibilityChange)

            const animate = () => {
                frame = window.requestAnimationFrame(animate)

                if (!active) {
                    return
                }

                const elapsed = clock.getElapsedTime()

                pointer.x += (target.x - pointer.x) * 0.045
                pointer.y += (target.y - pointer.y) * 0.045

                world.rotation.y = pointer.x * 0.16 + Math.sin(elapsed * 0.16) * 0.05
                world.rotation.x = pointer.y * 0.1

                forms.forEach((form, index) => {
                    const wobble = Math.sin(elapsed * form.speed + form.seed)
                    form.mesh.position.x =
                        form.base.x + Math.cos(elapsed * 0.22 + index) * 0.09 + pointer.x * 0.12
                    form.mesh.position.y =
                        form.base.y + wobble * 0.12 - pointer.y * 0.1
                    form.mesh.rotation.x = elapsed * 0.06 + form.seed
                    form.mesh.rotation.y = elapsed * 0.08 + form.seed
                    form.mesh.scale.x = form.mesh.scale.x * 0.995 + (1 + wobble * 0.02) * 0.005
                    form.mesh.scale.y = form.mesh.scale.y * 0.995 + (1 - wobble * 0.02) * 0.005
                })

                particles.rotation.y = elapsed * 0.018 + pointer.x * 0.04
                particles.rotation.x = pointer.y * 0.03

                ring.rotation.z = 0.3 + elapsed * 0.02

                renderer.render(scene, camera)
            }

            animate()

            const cleanup = () => {
                window.cancelAnimationFrame(frame)
                resizeObserver.disconnect()
                visibilityObserver.disconnect()
                document.removeEventListener('visibilitychange', onVisibilityChange)
                host.removeEventListener('pointermove', onPointerMove)
                host.removeEventListener('pointerleave', onPointerLeave)

                forms.forEach((form) => {
                    form.mesh.geometry.dispose()
                })
                materials.forEach((material) => material.dispose())
                ringGeometry.dispose()
                ringMaterial.dispose()
                particleGeometry.dispose()
                particleMaterial.dispose()
                renderer.dispose()
            }

            window.addEventListener('pagehide', cleanup, { once: true })
        })
        .catch(() => {
            document.documentElement.classList.add('no-webgl')
        })

    const schedule = () => {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(startScene, { timeout: 2000 })
        } else {
            window.setTimeout(startScene, 400)
        }
    }

    if (document.readyState === 'complete') {
        schedule()
    } else {
        window.addEventListener('load', schedule, { once: true })
    }
}
