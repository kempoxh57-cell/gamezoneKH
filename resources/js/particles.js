import {
    WebGLRenderer,
    Scene,
    PerspectiveCamera,
    BufferGeometry,
    Float32BufferAttribute,
    Points,
    PointsMaterial,
} from "three";
export function start(hero) {
    const canvas = document.createElement("canvas");
    const context = canvas.getContext("webgl2", {
        alpha: true,
        powerPreference: "low-power",
    });
    if (!context) return;
    const renderer = new WebGLRenderer({ canvas, context, alpha: true }),
        scene = new Scene(),
        camera = new PerspectiveCamera(55, 1, 0.1, 50);
    document.querySelector("#particles").append(canvas);
    camera.position.z = 6;
    const geometry = new BufferGeometry(),
        coords = [];
    for (let i = 0; i < 135; i++)
        coords.push(
            Math.random() * 17 - 7,
            Math.random() * 8 - 4,
            Math.random() * 5 - 3,
        );
    geometry.setAttribute("position", new Float32BufferAttribute(coords, 3));
    const points = new Points(
        geometry,
        new PointsMaterial({
            size: 0.018,
            color: 0xf9a3ff,
            transparent: true,
            opacity: 0.55,
        }),
    );
    scene.add(points);
    new ResizeObserver(() => {
        renderer.setSize(hero.clientWidth, hero.clientHeight, false);
        camera.aspect = hero.clientWidth / hero.clientHeight;
        camera.updateProjectionMatrix();
    }).observe(hero);
    let offset = 0;
    hero.addEventListener(
        "pointermove",
        (e) => (offset = (e.clientX / innerWidth - 0.5) * 0.12),
    );
    const draw = (t) => {
        points.rotation.y += (offset - points.rotation.y) * 0.035;
        points.rotation.z = Math.sin(t * 0.00012) * 0.16;
        renderer.render(scene, camera);
    };
    new IntersectionObserver(([e]) =>
        renderer.setAnimationLoop(e.isIntersecting ? draw : null),
    ).observe(hero);
}
