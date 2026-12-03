export function refreshAdminProductCopyRevisions(root, fields) {
    for (const section of root.querySelectorAll('[data-copy-field]')) {
        const field = fields?.[section.dataset.copyField];
        const display = section.querySelector('[data-copy-display]');
        const displayed = display.hasAttribute('data-empty') ? '' : display.textContent;
        if (field?.value === displayed) section.dataset.copyRevision = field.revision;
    }
}

export function mountAdminProductCopy(root, createInlineTextarea) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    for (const section of root.querySelectorAll('[data-copy-field]')) {
        const { copyField: field, copyLabel: label, copyEmpty: empty, copyLimit: limit } = section.dataset;
        const display = section.querySelector('[data-copy-display]');
        const host = section.querySelector('[data-copy-editor]');
        let value = display.dataset.empty !== undefined ? '' : display.textContent;
        const editor = createInlineTextarea(host, {
            label, value, rows: field === 'summary' ? 4 : 6,
            formatValue: () => 'Edit',
            validate(draft) {
                if (Array.from(draft.trim()).length > Number(limit)) return `Use at most ${limit} characters.`;
            },
            async onSave(draft) {
                const data = new FormData();
                const revision = section.dataset.copyRevision;
                for (const [key, entry] of Object.entries({ csrf: token, field, value: draft, revision })) {
                    data.set(key, entry);
                }
                const response = await fetch(root.dataset.adminProductCopy, {
                    method: 'POST', body: data, headers: { Accept: 'application/json' },
                });
                const result = await response.json().catch(() => null);
                if (!response.ok || typeof result?.value !== 'string' || typeof result.revision !== 'string') {
                    throw new Error(result?.error || `${label} could not be saved. Try again.`);
                }
                section.dataset.copyRevision = result.revision;
                value = result.value;
                display.textContent = value || empty;
                display.toggleAttribute('data-empty', value === '');
            },
            onStateChange({ active, value: editorValue }) {
                section.toggleAttribute('data-editing', active);
                host.querySelector('.ui-inline-view').setAttribute('aria-label', `Edit ${label}`);
                if (!active && editorValue !== value) {
                    queueMicrotask(() => {
                        if (!editor.getState().active) editor.update({ value });
                    });
                }
            },
        });
    }
}
