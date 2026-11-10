{{-- Kotak tanda tangan dengan jari/mouse. Hasilnya PNG (data URL) disimpan ke isian formulir. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:ignore
        x-data="{
            state: $wire.$entangle('{{ $getStatePath() }}'),
            drawing: false,
            hasInk: false,
            ctx: null,
            init() {
                this.$nextTick(() => this.resize());
            },
            resize() {
                const canvas = this.$refs.canvas;
                const ratio = Math.max(window.devicePixelRatio || 1, 1);
                if (canvas.offsetWidth === 0 || canvas.width === Math.round(canvas.offsetWidth * ratio)) return;
                canvas.width = Math.round(canvas.offsetWidth * ratio);
                canvas.height = Math.round(canvas.offsetHeight * ratio);
                this.ctx = canvas.getContext('2d');
                this.ctx.scale(ratio, ratio);
                this.ctx.lineWidth = 2.4;
                this.ctx.lineCap = 'round';
                this.ctx.lineJoin = 'round';
                this.ctx.strokeStyle = '#111827';
            },
            point(event) {
                const rect = this.$refs.canvas.getBoundingClientRect();
                return { x: event.clientX - rect.left, y: event.clientY - rect.top };
            },
            start(event) {
                if (! this.hasInk) this.resize();
                this.drawing = true;
                const p = this.point(event);
                this.ctx.beginPath();
                this.ctx.moveTo(p.x, p.y);
                this.$refs.canvas.setPointerCapture(event.pointerId);
            },
            move(event) {
                if (! this.drawing) return;
                const p = this.point(event);
                this.ctx.lineTo(p.x, p.y);
                this.ctx.stroke();
                this.hasInk = true;
            },
            end() {
                if (! this.drawing) return;
                this.drawing = false;
                if (this.hasInk) this.state = this.$refs.canvas.toDataURL('image/png');
            },
            clear() {
                this.ctx.clearRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height);
                this.hasInk = false;
                this.state = null;
            },
        }"
        class="cp-signature"
    >
        <canvas
            x-ref="canvas"
            x-on:pointerdown.prevent="start($event)"
            x-on:pointermove.prevent="move($event)"
            x-on:pointerup="end()"
            x-on:pointerleave="end()"
            style="touch-action: none; width: 100%; height: 180px; display: block; border-radius: 16px; background: #fff; border: 1px dashed rgb(36 34 31 / .25); cursor: crosshair;"
        ></canvas>
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 6px; font-size: .85rem; opacity: .7;">
            <span>Tanda tangan di kotak ini dengan jari atau mouse.</span>
            <button type="button" x-on:click="clear()" style="text-decoration: underline;">Ulangi</button>
        </div>
    </div>
</x-dynamic-component>
