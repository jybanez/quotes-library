export function bindCollectionOrdering(saved, moveRow, {
    scroller = saved.closest('.customer-content'),
    rowAttribute = 'data-saved-quote',
    gripSelector = '[data-collection-grip]',
    previewClass = 'customer-collection-drag-preview',
    previewRoot = saved.ownerDocument.body,
} = {}) {
    let drag;
    let suppressClick;

    function markTarget(target, placement) {
        if (target === drag.target && placement === drag.placement) return;
        drag.target?.removeAttribute('data-order-drop');
        drag.target = target;
        drag.placement = placement;
        if (target) target.dataset.orderDrop = placement;
    }

    function liftCard() {
        const bounds = drag.row.getBoundingClientRect();
        const preview = drag.row.cloneNode(true);
        preview.removeAttribute(rowAttribute);
        preview.classList.add(previewClass);
        preview.inert = true;
        preview.setAttribute('aria-hidden', 'true');
        preview.style.width = bounds.width + 'px';
        drag.preview = preview;
        drag.grabX = drag.startX - bounds.left;
        drag.grabY = drag.startY - bounds.top;
        drag.row.setAttribute('data-order-dragging', '');
        previewRoot.append(preview);
    }

    function findTarget() {
        const bounds = drag.list.getBoundingClientRect();
        const viewport = scroller.getBoundingClientRect();
        if (drag.x < bounds.left || drag.x > bounds.right || drag.y < viewport.top || drag.y > viewport.bottom) {
            markTarget(null);
            return;
        }
        const rows = Array.from(drag.list.children);
        const target = rows.find(row => drag.y < row.getBoundingClientRect().bottom) ?? rows.at(-1);
        if (!target) return markTarget(null);
        const rect = target.getBoundingClientRect();
        markTarget(target !== drag.row ? target : null, drag.y < (rect.top + rect.bottom) / 2 ? 'before' : 'after');
    }

    function scrollWhileDragging() {
        if (!drag.list.isConnected) {
            finish(false);
            return;
        }
        const { top, bottom } = scroller.getBoundingClientRect();
        if (drag.y >= top && drag.y <= bottom) {
            if (drag.y < top + 42) scroller.scrollTop -= 12;
            else if (drag.y > bottom - 42) scroller.scrollTop += 12;
        }
        findTarget();
        drag.frame = requestAnimationFrame(scrollWhileDragging);
    }

    function finish(drop) {
        if (!drag) return;
        const { grip, row, preview, target, placement, frame, pointerId } = drag;
        drag = undefined;
        cancelAnimationFrame(frame);
        preview?.remove();
        row.removeAttribute('data-order-dragging');
        target?.removeAttribute('data-order-drop');
        if (grip.hasPointerCapture(pointerId)) grip.releasePointerCapture(pointerId);
        if (frame) suppressClick = grip;
        if (drop && target) void moveRow(grip, placement, target);
    }

    saved.addEventListener('pointerdown', event => {
        const grip = event.target.closest(gripSelector);
        if (!grip || grip.disabled || !event.isPrimary || event.button !== 0 || drag) return;
        suppressClick = undefined;
        if (saved.hasAttribute('aria-busy')) return;
        const row = grip.closest(`[${rowAttribute}]`);
        drag = { grip, row, list: row.parentElement, pointerId: event.pointerId, startX: event.clientX, startY: event.clientY };
        grip.setPointerCapture(event.pointerId);
    });
    saved.addEventListener('pointermove', event => {
        if (drag?.pointerId !== event.pointerId) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.preview && Math.hypot(drag.x - drag.startX, drag.y - drag.startY) < 5) return;
        if (!drag.preview) liftCard();
        drag.preview.style.transform = `translate3d(${drag.x - drag.grabX}px, ${drag.y - drag.grabY}px, 0)`;
        if (!drag.frame) {
            scrollWhileDragging();
        } else {
            findTarget();
        }
    });
    saved.addEventListener('pointerup', event => {
        if (drag?.pointerId === event.pointerId) finish(true);
    });
    for (const type of ['pointercancel', 'lostpointercapture']) {
        saved.addEventListener(type, event => {
            if (drag?.pointerId === event.pointerId) finish(false);
        });
    }
    saved.addEventListener('click', event => {
        if (event.detail && event.target.closest(gripSelector) === suppressClick) {
            event.preventDefault();
            event.stopPropagation();
            suppressClick = undefined;
        }
    }, true);
    saved.addEventListener('keydown', event => {
        const grip = event.target.closest(gripSelector);
        if (!grip) return;
        if (drag) {
            if (event.key === 'Escape') {
                event.preventDefault();
                finish(false);
            }
            return;
        }
        const placement = { ArrowUp: 'up', ArrowDown: 'down' }[event.key];
        if (!placement || grip.getAttribute('aria-expanded') === 'true') return;
        event.preventDefault();
        event.stopPropagation();
        if (grip.hasAttribute('data-can-move-' + placement)) void moveRow(grip, placement);
    }, true);
    return () => finish(false);
}
