/**
 * Wrap the monthly Filament widgets in a personal, explicitly saved GridStack layout.
 * Keep the grid outside Alpine's reactive proxy so library state remains private.
 */
export const createMonthlyDashboard = (GridStack, initialLayout, messages) => {
    let grid;
    let savedLayout = structuredClone(initialLayout);
    let media;
    let onBreakpoint;
    let contentObserver;
    let contentFrame;
    let chartFrame;
    let destroyed = false;
    const contentWidgets = ['income', 'expenses', 'remaining', 'transfers', 'participants', 'budgets'];

    return {
        editing: false,
        saving: false,
        mobile: false,
        status: '',
        failed: false,

        /** Initialize the existing widget elements after Alpine has mounted them. */
        init() {
            this.$nextTick(() => {
                if (destroyed || grid) return;
                grid = GridStack.init({
                    column: 12,
                    cellHeight: 96,
                    margin: 8,
                    minRow: 1,
                    maxRow: 120,
                    animate: true,
                    mode: 'top',
                    staticGrid: true,
                    handle: '.hh-widget-drag',
                    resizable: { handles: 'se' },
                    alwaysShowResizeHandle: true,
                    columnOpts: { breakpointForWindow: true, breakpoints: [{ w: 767, c: 1 }] },
                }, this.$refs.grid);

                media = window.matchMedia('(max-width: 767px)');
                onBreakpoint = () => {
                    if (destroyed || !grid) return;
                    this.mobile = media.matches;
                    grid.setStatic(!this.editing || this.mobile);
                    this.resizeCharts();
                };
                media.addEventListener('change', onBreakpoint);
                onBreakpoint();
                grid.on('resizestop dragstop', () => this.resizeCharts());
                contentObserver = new ResizeObserver(() => this.fitContentWidgets());
                for (const id of contentWidgets) {
                    const element = this.findWidget(id);
                    if (element) {
                        element.gridstackNode.resizeToContentParent = '.hh-widget-body';
                    }
                    const content = element?.querySelector('.hh-widget-body > .fi-wi-widget');
                    if (content) contentObserver.observe(content);
                }
                this.fitContentWidgets();
            });
        },

        /** Remove library listeners when Livewire navigation destroys this dashboard. */
        destroy() {
            if (destroyed) return;
            destroyed = true;
            media?.removeEventListener('change', onBreakpoint);
            contentObserver?.disconnect();
            cancelAnimationFrame(contentFrame);
            cancelAnimationFrame(chartFrame);
            const previousGrid = grid;
            grid = undefined;
            previousGrid?.destroy(false);
        },

        /** Ignore elements whose GridStack node has already been removed during DOM replacement. */
        findWidget(id) {
            return grid?.getGridItems().find((item) => item.gridstackNode?.id === id);
        },

        /** Enable deliberate layout editing without interfering with normal widget interactions. */
        edit() {
            if (!grid || this.mobile) return;
            this.status = '';
            this.failed = false;
            this.editing = true;
            grid.setStatic(false);
        },

        /** Restore the last saved layout locally, including changes pushed onto neighboring widgets. */
        cancel() {
            if (!grid || this.saving) return;
            grid.load(structuredClone(savedLayout), false);
            grid.setStatic(true);
            this.editing = false;
            this.status = '';
            this.failed = false;
            this.resizeCharts();
        },

        /** Persist only geometry, never widget HTML, component names or another account's ID. */
        async save() {
            if (!grid || this.saving || this.mobile) return;
            const layout = grid.save(false, false, undefined, 12)
                .map(({ id, x = 0, y = 0, w, h, minW, minH }) => ({ id, x, y, w: w ?? minW ?? 1, h: h ?? minH ?? 1 }));
            await this.persist(() => this.$wire.saveDashboardLayout(layout));
        },

        /** Restore and persist this user's default layout without affecting any other account. */
        async reset() {
            if (!grid || this.saving) return;
            await this.persist(() => this.$wire.resetDashboardLayout());
        },

        /** Keep unsaved changes available when validation, authentication or the network fails. */
        async persist(request) {
            this.saving = true;
            this.failed = false;
            grid.setStatic(true);
            try {
                const result = await request();
                if (destroyed) return;
                if (!Array.isArray(result) || result.length !== savedLayout.length) throw new Error('Layout not saved');
                savedLayout = structuredClone(result);
                grid.load(structuredClone(savedLayout), false);
                this.editing = false;
                this.status = messages.saved;
            } catch {
                if (destroyed) return;
                this.failed = true;
                this.status = messages.error;
            } finally {
                if (!destroyed && grid) {
                    this.saving = false;
                    grid.setStatic(!this.editing || this.mobile);
                    this.resizeCharts();
                }
            }
        },

        /** Support arrow-key movement and Shift+arrow resizing from each widget's drag button. */
        keyboard(event, id) {
            if (!grid || !this.editing || this.saving || this.mobile) return;
            const directions = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
            const delta = directions[event.key];
            if (!delta) return;
            event.preventDefault();
            event.stopPropagation();
            const element = this.findWidget(id);
            const node = element?.gridstackNode;
            if (!node) return;
            const [dx, dy] = delta;
            const changes = event.shiftKey
                ? { w: Math.max(node.minW, Math.min(12 - node.x, node.w + dx)), h: Math.max(node.minH, Math.min(20, 120 - node.y, node.h + dy)) }
                : { x: Math.max(0, Math.min(12 - node.w, node.x + dx)), y: Math.max(0, Math.min(120 - node.h, node.y + dy)) };
            grid.update(element, changes);
            this.resizeCharts();
        },

        /** Allow Filament's Chart.js canvases to refit after a widget or viewport changes size. */
        resizeCharts() {
            if (destroyed || !grid) return;
            this.fitContentWidgets();
            cancelAnimationFrame(chartFrame);
            chartFrame = requestAnimationFrame(() => {
                if (!destroyed && grid) window.dispatchEvent(new Event('resize'));
            });
        },

        /** Fit content-driven cards and close empty rows after content, width or disclosure changes. */
        fitContentWidgets() {
            if (destroyed || !grid) return;
            cancelAnimationFrame(contentFrame);
            contentFrame = requestAnimationFrame(() => {
                if (destroyed || !grid) return;
                for (const id of contentWidgets) {
                    const element = this.findWidget(id);
                    if (element) grid.resizeToContent(element);
                }
            });
        },
    };
};
