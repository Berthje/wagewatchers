import {
    InstancedBufferAttribute, InstancedBufferGeometry, InterleavedBuffer, InterleavedBufferAttribute,
    Matrix3, Mesh, OrthographicCamera, PlaneGeometry, Points, BufferGeometry, Scene,
    ShaderMaterial, Vector2, WebGLRenderer,
} from 'three'
import { camera, globeBox } from './projection'
import { pixelRatio, type LandCloud, type Renderer } from './renderer'
import type { Frame } from './data'

const dotsVertex = `
    attribute float pitch;
    uniform mat3 basis;
    uniform vec2 screenSize, center;
    uniform float radius, distanceToCenter, focal, dpr;
    varying float alpha;
    void main() {
        vec3 p = basis * position;
        float d = distanceToCenter;
        float facing = (d * p.z - 1.) / sqrt(max(1.e-7, d*d + 1. - 2.*d*p.z));
        float scale = focal / max(.0001, d - p.z);
        vec2 screen = center + radius * scale * p.xy * vec2(1., -1.);
        gl_Position = vec4((screen * 2. / screenSize - 1.) * vec2(1., -1.), 0., 1.);
        gl_PointSize = dpr * clamp(pitch * radius * scale * .413, .85, 3.15);
        alpha = .68 * pow(clamp(facing, 0., 1.), .74) * smoothstep(.025,.11,facing);
    }
`
const dotsFragment = `
    varying float alpha;
    void main() {
        float r = length(gl_PointCoord - .5);
        float coverage = 1. - smoothstep(.32,.5,r);
        gl_FragColor = vec4(.354,.407,.656,coverage * alpha);
    }
`

// A camera-facing quad anchored at the projected geographic normal. Stems
// use screen units so that the numeric legend survives a geographic zoom.
const stemsVertex = `
    attribute vec4 anchor;
    attribute float selected, lean;
    uniform vec2 screenSize;
    varying vec2 offset;
    varying float h, opacity, isActive, slope;
    void main() {
        h = anchor.z;
        opacity = anchor.w;
        isActive = selected;
        slope = lean / max(.01,h);
        offset = vec2(position.x * 17., (position.y + 1.) * .5 * (h + 36.) - 18.);
        vec2 screen = anchor.xy + vec2(offset.x + slope * offset.y, -offset.y);
        gl_Position = vec4((screen * 2. / screenSize - 1.) * vec2(1., -1.), 0., 1.);
    }
`
const stemsFragment = `
    varying vec2 offset;
    varying float h, opacity, isActive, slope;
    void main() {
        float t = clamp(offset.y / max(h,.01),0.,1.);
        float d = length(offset - vec2(0., t * h));
        float tip = length(vec2(offset.x + (offset.y-h)*slope, offset.y - h));
        float foot = length(vec2(offset.x + offset.y*slope, offset.y));
        float line = 1. - smoothstep(.40 + isActive*.5,1.30 + isActive*.65,d);
        float head = 1. - smoothstep(1.65 + isActive*1.05,2.7 + isActive*1.05,tip);
        float base = 1. - smoothstep(1.3,2.25,foot);
        float glow = .18*exp(-.075*d*d) + (.28+.13*isActive)*exp(-.029*tip*tip);
        float ring = isActive * (1.-smoothstep(.2,1.12,abs(tip-7.)));
        vec3 color = mix(vec3(.39,.20,.99), vec3(.99,.035,.59), t);
        color = mix(color, vec3(1.,.92,1.), head * (1. - smoothstep(.35,1.7,tip)));
        float alpha = min(1., max(max(line, head), base) + glow + .64*ring);
        gl_FragColor = vec4(color, alpha * opacity);
    }
`

export function webgl(canvas: HTMLCanvasElement, cloud: LandCloud, context: WebGL2RenderingContext): Renderer {
    const renderer = new WebGLRenderer({canvas, context, alpha: true, depth: false, antialias: false})
    renderer.setClearColor(0x000000, 0)
    const scene = new Scene()
    const lens = new OrthographicCamera(-1, 1, 1, -1, 0, 3)
    lens.position.z = 1
    const basis = new Matrix3(), screenSize = new Vector2(), center = new Vector2()
    const uniforms = {
        basis: {value: basis}, screenSize: {value: screenSize}, center: {value: center},
        radius: {value: 1}, dpr: {value: 1}, distanceToCenter: {value: 1}, focal: {value: 1},
    }
    const dotsMaterial = new ShaderMaterial({
        uniforms, transparent: true, depthTest: false, depthWrite: false,
        vertexShader: dotsVertex, fragmentShader: dotsFragment,
    })
    const dots = new Points(new BufferGeometry(), dotsMaterial)
    dots.frustumCulled = false
    const stemMaterial = new ShaderMaterial({
        uniforms: {screenSize: uniforms.screenSize}, transparent: true, depthWrite: false, depthTest: false,
        vertexShader: stemsVertex, fragmentShader: stemsFragment,
    })
    const quad = new PlaneGeometry(2, 2)
    const columns = new InstancedBufferGeometry()
    columns.setAttribute('position', quad.attributes.position)
    columns.setIndex(quad.getIndex())
    const stems = new Mesh(columns, stemMaterial)
    stems.frustumCulled = false
    stems.renderOrder = 1
    scene.add(dots, stems)
    let lastPoints: Float32Array | undefined
    let anchors: InstancedBufferAttribute, selection: InstancedBufferAttribute, lean: InstancedBufferAttribute
    let ready = true, reduced = false
    renderer.debug.onShaderError = () => { ready = false }

    function draw(frame: Frame) {
        const {width, height} = frame.size
        const ratio = reduced ? Math.min(1, pixelRatio()) : pixelRatio()
        if (width !== screenSize.x || height !== screenSize.y || ratio !== uniforms.dpr.value) {
            screenSize.set(width, height)
            renderer.setPixelRatio(ratio)
            renderer.setSize(width, height, false)
            uniforms.dpr.value = ratio
        }
        const cam = camera(frame.view), box = globeBox(frame.size)
        center.set(box.x, box.y)
        uniforms.radius.value = box.radius
        uniforms.distanceToCenter.value = cam.distance
        uniforms.focal.value = cam.focal
        basis.set(...cam.east, ...cam.north, ...cam.front)
        const points = cloud.visible(frame, cam, reduced)
        if (lastPoints !== points) {
            const buffer = new InterleavedBuffer(points, 4)
            dots.geometry.dispose()
            dots.geometry = new BufferGeometry()
                .setAttribute('position', new InterleavedBufferAttribute(buffer, 3, 0))
                .setAttribute('pitch', new InterleavedBufferAttribute(buffer, 1, 3))
            lastPoints = points
        }
        const n = frame.marks.length
        if (!anchors || n > anchors.count) {
            const capacity = Math.max(128, n)
            anchors = new InstancedBufferAttribute(new Float32Array(capacity * 4), 4)
            selection = new InstancedBufferAttribute(new Float32Array(capacity), 1)
            lean = new InstancedBufferAttribute(new Float32Array(capacity), 1)
            columns.setAttribute('anchor', anchors)
            columns.setAttribute('selected', selection)
            columns.setAttribute('lean', lean)
        }
        columns.instanceCount = n
        const marks = [...frame.marks].sort((a,b) => Number(a.id === frame.selected) - Number(b.id === frame.selected))
        marks.forEach((m, i) => {
            anchors.setXYZW(i, m.foot, m.y, m.height, m.opacity)
            lean.setX(i, m.x - m.foot)
            selection.setX(i, Number(m.id === frame.selected))
        })
        anchors.needsUpdate = selection.needsUpdate = lean.needsUpdate = true
        renderer.render(scene, lens)
        if (!ready || context.isContextLost()) throw new Error('Map renderer unavailable')
    }
    return {
        draw,
        reduce() { reduced = true },
        dispose() {
            dots.geometry.dispose()
            columns.dispose()
            quad.dispose()
            dotsMaterial.dispose()
            stemMaterial.dispose()
            renderer.dispose()
        },
    }
}
