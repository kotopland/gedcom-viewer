<script setup lang="ts">
import { RotateCcw, ZoomIn, ZoomOut } from '@lucide/vue';
import { ref, computed, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        src: string;
        alt?: string;
        imgClass?: string;
        minScale?: number;
        maxScale?: number;
    }>(),
    {
        alt: '',
        imgClass:
            'max-h-[70vh] max-w-full rounded-lg object-contain shadow-2xl',
        minScale: 1,
        maxScale: 5,
    },
);

const containerRef = ref<HTMLElement | null>(null);
const imgRef = ref<HTMLImageElement | null>(null);

const scale = ref(1);
const panX = ref(0);
const panY = ref(0);
const isInteracting = ref(false);

// Pinch state
let initialPinchDistance: number | null = null;
let initialPinchScale = 1;
let initialPinchFocalX = 0;
let initialPinchFocalY = 0;
let initialPinchPanX = 0;
let initialPinchPanY = 0;

// Drag / pan state (touch + mouse)
let isDragging = false;
let dragStartX = 0;
let dragStartY = 0;
let dragStartPanX = 0;
let dragStartPanY = 0;
let touchMoved = false;

// Double-tap state
let lastTapTime = 0;
let lastTapX = 0;
let lastTapY = 0;

const isZoomed = computed(() => scale.value > 1.01);

const transformStyle = computed(() => ({
    transform: `translate3d(${panX.value}px, ${panY.value}px, 0) scale(${scale.value})`,
    transformOrigin: 'center center',
    transition: isInteracting.value ? 'none' : 'transform 180ms ease-out',
}));

const clampScale = (value: number): number =>
    Math.min(props.maxScale, Math.max(props.minScale, value));

const getCenterOffset = (clientX: number, clientY: number) => {
    if (!containerRef.value) {
        return { x: 0, y: 0 };
    }

    const rect = containerRef.value.getBoundingClientRect();

    return {
        x: clientX - (rect.left + rect.width / 2),
        y: clientY - (rect.top + rect.height / 2),
    };
};

const clampPan = (x: number, y: number, currentScale: number) => {
    if (!containerRef.value || !imgRef.value || currentScale <= 1) {
        return { x: 0, y: 0 };
    }

    const containerRect = containerRef.value.getBoundingClientRect();
    const baseWidth = imgRef.value.offsetWidth || containerRect.width;
    const baseHeight = imgRef.value.offsetHeight || containerRect.height;

    const maxPanX = Math.max(
        0,
        (baseWidth * currentScale - containerRect.width) / 2,
    );
    const maxPanY = Math.max(
        0,
        (baseHeight * currentScale - containerRect.height) / 2,
    );

    return {
        x: Math.min(maxPanX, Math.max(-maxPanX, x)),
        y: Math.min(maxPanY, Math.max(-maxPanY, y)),
    };
};

const resetZoom = () => {
    isInteracting.value = false;
    scale.value = 1;
    panX.value = 0;
    panY.value = 0;
};

const zoomToPoint = (targetScale: number, clientX: number, clientY: number) => {
    const newScale = clampScale(targetScale);

    if (newScale <= 1.01) {
        resetZoom();

        return;
    }

    const focal = getCenterOffset(clientX, clientY);
    const contentX = (focal.x - panX.value) / scale.value;
    const contentY = (focal.y - panY.value) / scale.value;

    const clamped = clampPan(
        focal.x - contentX * newScale,
        focal.y - contentY * newScale,
        newScale,
    );

    isInteracting.value = false;
    scale.value = Math.round(newScale * 100) / 100;
    panX.value = Math.round(clamped.x);
    panY.value = Math.round(clamped.y);
};

const stepZoom = (delta: number) => {
    const newScale = clampScale(scale.value + delta);

    if (newScale <= 1.01) {
        resetZoom();

        return;
    }

    const clamped = clampPan(panX.value, panY.value, newScale);
    isInteracting.value = false;
    scale.value = Math.round(newScale * 100) / 100;
    panX.value = Math.round(clamped.x);
    panY.value = Math.round(clamped.y);
};

const onTouchStart = (e: TouchEvent) => {
    if (e.touches.length === 2) {
        e.preventDefault();
        isDragging = false;
        isInteracting.value = true;
        touchMoved = true;

        const t1 = e.touches[0];
        const t2 = e.touches[1];
        const focal = getCenterOffset(
            (t1.clientX + t2.clientX) / 2,
            (t1.clientY + t2.clientY) / 2,
        );

        initialPinchDistance = Math.hypot(
            t1.clientX - t2.clientX,
            t1.clientY - t2.clientY,
        );
        initialPinchScale = scale.value;
        initialPinchFocalX = focal.x;
        initialPinchFocalY = focal.y;
        initialPinchPanX = panX.value;
        initialPinchPanY = panY.value;
    } else if (e.touches.length === 1) {
        const touch = e.touches[0];
        touchMoved = false;

        if (scale.value > 1.01) {
            isDragging = true;
            isInteracting.value = true;
            dragStartX = touch.clientX;
            dragStartY = touch.clientY;
            dragStartPanX = panX.value;
            dragStartPanY = panY.value;
        }
    }
};

const onTouchMove = (e: TouchEvent) => {
    if (e.touches.length === 2 && initialPinchDistance) {
        e.preventDefault();
        touchMoved = true;

        const t1 = e.touches[0];
        const t2 = e.touches[1];
        const currentDistance = Math.hypot(
            t1.clientX - t2.clientX,
            t1.clientY - t2.clientY,
        );

        if (currentDistance <= 0) {
            return;
        }

        const currentFocal = getCenterOffset(
            (t1.clientX + t2.clientX) / 2,
            (t1.clientY + t2.clientY) / 2,
        );

        const newScale = clampScale(
            initialPinchScale * (currentDistance / initialPinchDistance),
        );

        const contentX =
            (initialPinchFocalX - initialPinchPanX) / initialPinchScale;
        const contentY =
            (initialPinchFocalY - initialPinchPanY) / initialPinchScale;

        const clamped = clampPan(
            currentFocal.x - contentX * newScale,
            currentFocal.y - contentY * newScale,
            newScale,
        );

        scale.value = Math.round(newScale * 100) / 100;
        panX.value = Math.round(clamped.x);
        panY.value = Math.round(clamped.y);
    } else if (e.touches.length === 1 && isDragging && scale.value > 1.01) {
        e.preventDefault();
        const touch = e.touches[0];
        const dx = touch.clientX - dragStartX;
        const dy = touch.clientY - dragStartY;

        if (Math.hypot(dx, dy) > 4) {
            touchMoved = true;
        }

        const clamped = clampPan(
            dragStartPanX + dx,
            dragStartPanY + dy,
            scale.value,
        );

        panX.value = Math.round(clamped.x);
        panY.value = Math.round(clamped.y);
    }
};

const onTouchEnd = (e: TouchEvent) => {
    if (e.touches.length === 1) {
        // Transition smoothly from 2-finger pinch to 1-finger pan
        initialPinchDistance = null;

        if (scale.value > 1.01) {
            const touch = e.touches[0];
            isDragging = true;
            isInteracting.value = true;
            dragStartX = touch.clientX;
            dragStartY = touch.clientY;
            dragStartPanX = panX.value;
            dragStartPanY = panY.value;
        } else {
            isDragging = false;
        }

        return;
    }

    if (e.touches.length === 0) {
        const wasPinching = initialPinchDistance !== null;
        initialPinchDistance = null;
        isDragging = false;
        isInteracting.value = false;

        if (scale.value <= 1.01) {
            resetZoom();
        }

        // Handle double-tap zoom toggle
        if (!wasPinching && !touchMoved && e.changedTouches.length === 1) {
            const tap = e.changedTouches[0];
            const now = Date.now();
            const tapDist = Math.hypot(
                tap.clientX - lastTapX,
                tap.clientY - lastTapY,
            );

            if (now - lastTapTime < 300 && tapDist < 30) {
                if (scale.value > 1.01) {
                    resetZoom();
                } else {
                    zoomToPoint(2.5, tap.clientX, tap.clientY);
                }

                lastTapTime = 0;
            } else {
                lastTapTime = now;
                lastTapX = tap.clientX;
                lastTapY = tap.clientY;
            }
        }
    }
};

const onWheel = (e: WheelEvent) => {
    e.preventDefault();
    const zoomFactor = e.deltaY < 0 ? 1.15 : 1 / 1.15;
    zoomToPoint(scale.value * zoomFactor, e.clientX, e.clientY);
};

const onDoubleClick = (e: MouseEvent) => {
    if (scale.value > 1.01) {
        resetZoom();
    } else {
        zoomToPoint(2.5, e.clientX, e.clientY);
    }
};

const onMouseDown = (e: MouseEvent) => {
    if (scale.value <= 1.01 || e.button !== 0) {
        return;
    }

    e.preventDefault();
    isDragging = true;
    isInteracting.value = true;
    dragStartX = e.clientX;
    dragStartY = e.clientY;
    dragStartPanX = panX.value;
    dragStartPanY = panY.value;

    const onMouseMove = (moveEvent: MouseEvent) => {
        if (!isDragging) {
            return;
        }

        const clamped = clampPan(
            dragStartPanX + (moveEvent.clientX - dragStartX),
            dragStartPanY + (moveEvent.clientY - dragStartY),
            scale.value,
        );

        panX.value = Math.round(clamped.x);
        panY.value = Math.round(clamped.y);
    };

    const onMouseUp = () => {
        isDragging = false;
        isInteracting.value = false;
        window.removeEventListener('mousemove', onMouseMove);
        window.removeEventListener('mouseup', onMouseUp);
    };

    window.addEventListener('mousemove', onMouseMove);
    window.addEventListener('mouseup', onMouseUp);
};

watch(
    () => props.src,
    () => {
        resetZoom();
    },
);
</script>

<template>
    <div
        ref="containerRef"
        class="relative flex w-full flex-1 touch-none items-center justify-center overflow-hidden select-none"
        :class="
            isZoomed ? 'cursor-grab active:cursor-grabbing' : 'cursor-zoom-in'
        "
        @touchstart="onTouchStart"
        @touchmove="onTouchMove"
        @touchend="onTouchEnd"
        @touchcancel="onTouchEnd"
        @wheel="onWheel"
        @dblclick="onDoubleClick"
        @mousedown="onMouseDown"
    >
        <img
            ref="imgRef"
            :src="src"
            :alt="alt"
            :class="imgClass"
            :style="transformStyle"
            draggable="false"
            class="will-change-transform"
        />

        <!-- Zoom Controls -->
        <div
            class="absolute right-3 bottom-3 z-10 flex items-center gap-1 rounded-full bg-black/60 p-1 text-white backdrop-blur-xs"
            @touchstart.stop
            @touchmove.stop
            @touchend.stop
            @mousedown.stop
            @dblclick.stop
        >
            <button
                type="button"
                @click="stepZoom(-0.5)"
                :disabled="scale <= minScale"
                class="rounded-full p-1.5 transition-colors hover:bg-white/20 disabled:opacity-40"
                aria-label="Zoom out"
            >
                <ZoomOut class="h-4 w-4" />
            </button>
            <span
                class="min-w-[3rem] text-center text-xs font-medium tabular-nums"
            >
                {{ Math.round(scale * 100) }}%
            </span>
            <button
                type="button"
                @click="stepZoom(0.5)"
                :disabled="scale >= maxScale"
                class="rounded-full p-1.5 transition-colors hover:bg-white/20 disabled:opacity-40"
                aria-label="Zoom in"
            >
                <ZoomIn class="h-4 w-4" />
            </button>
            <button
                v-if="isZoomed"
                type="button"
                @click="resetZoom"
                class="rounded-full p-1.5 transition-colors hover:bg-white/20"
                aria-label="Reset zoom"
            >
                <RotateCcw class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
