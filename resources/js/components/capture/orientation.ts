/**
 * Where the phone's back camera is pointing, from the browser's motion angles.
 * Angles are in degrees: yaw clockwise, pitch up, roll clockwise.
 */

type Vector = [number, number, number];

export type Pose = {
    right: Vector;
    up: Vector;
    forward: Vector;
    yaw: number;
    pitch: number;
    roll: number;
};

export type Target = { yaw: number; pitch: number };

const RAD = Math.PI / 180;
const DEG = 180 / Math.PI;

const dot = (a: Vector, b: Vector): number =>
    a[0] * b[0] + a[1] * b[1] + a[2] * b[2];

export function direction(yaw: number, pitch: number): Vector {
    return [
        Math.sin(yaw * RAD) * Math.cos(pitch * RAD),
        Math.cos(yaw * RAD) * Math.cos(pitch * RAD),
        Math.sin(pitch * RAD),
    ];
}

export function pose(alpha: number, beta: number, gamma: number): Pose {
    const [cA, cB, cG] = [alpha, beta, gamma].map((v) => Math.cos(v * RAD));
    const [sA, sB, sG] = [alpha, beta, gamma].map((v) => Math.sin(v * RAD));

    const right: Vector = [
        cA * cG - sA * sB * sG,
        sA * cG + cA * sB * sG,
        -cB * sG,
    ];
    const up: Vector = [-sA * cB, cA * cB, sB];
    // The back camera looks out of the back of the screen.
    const forward: Vector = [
        -(cA * sG + sA * sB * cG),
        -(sA * sG - cA * sB * cG),
        -(cB * cG),
    ];
    const pitch = Math.asin(Math.max(-1, Math.min(1, forward[2]))) * DEG;
    // Straight up or down has no compass heading, so the phone's side gives it.
    const steep = Math.abs(pitch) > 70;

    return {
        right,
        up,
        forward,
        pitch,
        yaw: steep
            ? Math.atan2(-right[1], right[0]) * DEG
            : Math.atan2(forward[0], forward[1]) * DEG,
        roll: steep ? 0 : Math.atan2(-right[2], up[2]) * DEG,
    };
}

export const wrap = (degrees: number): number =>
    ((((degrees + 180) % 360) + 360) % 360) - 180;

/** Angle between where the camera points and a target. */
export function away(current: Pose, target: Target, startYaw: number): number {
    const aim = direction(target.yaw + startYaw, target.pitch);

    return (
        Math.acos(Math.max(-1, Math.min(1, dot(current.forward, aim)))) * DEG
    );
}

/**
 * Where a target appears on the picture, from -1 to 1 across and up, or null
 * when it is behind the camera or out of view.
 */
export function onScreen(
    current: Pose,
    target: Target,
    startYaw: number,
    fieldOfView: number,
    aspect: number,
): { x: number; y: number } | null {
    const aim = direction(target.yaw + startYaw, target.pitch);
    const depth = dot(aim, current.forward);

    if (depth <= 0.1) {
        return null;
    }

    const half = Math.tan((fieldOfView / 2) * RAD);
    const x = dot(aim, current.right) / depth / half;
    const y = dot(aim, current.up) / depth / (half / aspect);

    return Math.abs(x) <= 1 && Math.abs(y) <= 1 ? { x, y } : null;
}

/** The thirty photos of one capture: around the middle, then up, then down. */
export function captureTargets(): Target[] {
    const ring = (count: number, pitch: number): Target[] =>
        Array.from({ length: count }, (_, i) => ({
            yaw: wrap((360 / count) * i),
            pitch,
        }));

    return [
        ...ring(12, 0),
        ...ring(10, 45),
        ...ring(10, -45),
        { yaw: 0, pitch: 90 },
        { yaw: 0, pitch: -90 },
    ];
}
