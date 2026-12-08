import { prepareHelpers } from './helpers-ui.js?v=0.21.341-navbar';

async function changeQuoteEngagement(endpoint, action, reflection, version, reflectionId, requestId) {
    const body = new FormData();
    body.set('action', action);
    if (reflection !== undefined) body.set('reflection', reflection);
    if (version !== undefined) body.set('version', version);
    if (reflectionId !== undefined) body.set('reflection_id', reflectionId);
    if (requestId !== undefined) body.set('request_id', requestId);
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const response = await fetch(endpoint, { method: 'POST', headers: { 'X-CSRF-Token': token }, body });
    if (!response.ok) {
        const result = response.headers.get('content-type')?.startsWith('application/json') ? await response.json() : null;
        throw new Error(result?.error || 'Request returned HTTP ' + response.status + '.');
    }
    return response.json();
}

export function mountQuoteEngagement(root) {
    const reflections = root.querySelector('[data-quote-engagement]');
    const reaction = root.querySelector('[data-quote-reaction]');
    if (!reflections || !reaction) return;

    const reactionStatus = root.querySelector('[data-reaction-status]');
    const reactionIcon = reaction.querySelector('[data-reaction-icon]');
    const reactionCount = reaction.querySelector('[data-reaction-count]');
    const countDescription = root.querySelector('#quote-reaction-count');
    const endpoint = reflections.dataset.quoteEngagement;
    const change = (...args) => changeQuoteEngagement(endpoint, ...args);
    let createIcon;

    function showHeart(reacted) {
        reactionIcon.replaceChildren(createIcon(reacted ? 'actions.heart-filled' : 'actions.heart', { size: 20, strokeWidth: 1.75 }));
    }

    async function startReaction() {
        try {
            const helpers = await prepareHelpers('ui.icons');
            ({ createIcon } = await helpers.get('ui.icons'));
            showHeart(reaction.getAttribute('aria-pressed') === 'true');
            reaction.disabled = false;
        } catch (error) {
            reactionStatus.textContent = 'The reaction control could not load. ' + error.message;
            console.error('Quote reaction icon:', error);
        }
    }

    reaction.addEventListener('click', async () => {
        if (reaction.matches('[data-auth], [aria-busy]')) return;
        reaction.setAttribute('aria-busy', 'true');
        reactionStatus.textContent = '';
        try {
            const action = reaction.getAttribute('aria-pressed') === 'true' ? 'unreact' : 'react';
            const { reacted, count } = await change(action);
            showHeart(reacted);
            reaction.setAttribute('aria-pressed', String(reacted));
            reactionCount.textContent = count.toLocaleString('en');
            reactionCount.hidden = count === 0;
            countDescription.textContent = reactionCount.textContent + (count === 1 ? ' reaction' : ' reactions');
            reactionStatus.classList.add('sr');
            reactionStatus.textContent = (reacted ? 'Reaction added. ' : 'Reaction removed. ') + countDescription.textContent + '.';
        } catch (error) {
            reactionStatus.classList.remove('sr');
            reactionStatus.textContent = 'Could not save your reaction. ' + error.message;
            console.error('Quote reaction:', error);
        } finally {
            reaction.removeAttribute('aria-busy');
        }
    });

    void startReaction();
    const list = reflections.querySelector('[data-published-reflections]');
    mountReflectionInteractions(list, endpoint);
    mountReflectionEditing(reflections, list, endpoint);
}

export function mountMyReflections(root) {
    const list = root.querySelector('[data-my-reflections]');
    mountReflectionInteractions(list);
    mountReflectionEditing(root, list);
}

function mountReflectionEditing(root, list, sharedEndpoint) {
    const editor = root.querySelector('[data-reflection-editor]');
    if (!editor) return;
    const inline = editor.hasAttribute('data-inline-reflection-editor');
    const editorHome = editor.parentElement;
    const feedback = root.querySelector('[data-reflection-feedback]');
    const formatting = editor.querySelector('[data-reflection-formatting]');
    const cancel = editor.querySelector('[data-reflection-cancel]');
    const title = editor.querySelector('[data-reflection-title]');
    const empty = root.querySelector('[data-empty-reflections]');
    const change = (entry, ...args) => changeQuoteEngagement(entry?.dataset.engagementPath ?? sharedEndpoint, ...args);
    let composer;
    let editing = null;
    const dropdowns = new WeakMap();
    let menuComponents;

    formatting.addEventListener('click', event => {
        const marker = event.target.closest('[data-reflection-format]')?.dataset.reflectionFormat;
        if (!marker || !composer || composer.getState().options.busy) return;
        const input = composer.refs.input;
        const { value, selectionStart: start, selectionEnd: end } = input;
        const selected = value.slice(start, end);
        const marked = selected
            ? selected.replace(/\S(?:[^\n]*\S)?/gu, text => marker + text + marker)
            : marker + marker;
        const draft = value.slice(0, start) + marked + value.slice(end);
        if (draft.length > input.maxLength) {
            feedback.textContent = 'There is no room for formatting within the 500-character limit.';
            input.focus();
            return;
        }
        feedback.textContent = '';
        composer.setValue(draft);
        input.focus();
        const cursor = start + (selected ? marked.length : marker.length);
        input.setSelectionRange(cursor, cursor);
    });

    function labelInput() {
        composer.refs.input.setAttribute('aria-label', 'Your reflection');
        composer.refs.input.setAttribute('aria-describedby', 'public-reflection-help');
    }

    function showList() {
        list.hidden = list.children.length === 0;
        empty.hidden = !list.hidden;
    }

    function closeEditor() {
        composer?.destroy();
        composer = undefined;
        editor.hidden = true;
        formatting.hidden = true;
        cancel.hidden = true;
        const menu = editing?.querySelector('[data-reflection-menu]');
        if (menu) menu.disabled = false;
        if (inline) editorHome.append(editor);
        editing = null;
        return menu;
    }

    cancel.addEventListener('click', () => {
        if (composer?.getState().options.busy) return;
        closeEditor()?.focus();
        feedback.textContent = inline ? '' : 'Your reflection is posted.';
    });

    async function post({ text }) {
        if (composer.getState().options.busy) return;
        composer.setBusy(true);
        labelInput();
        const previous = editing;
        feedback.textContent = previous ? 'Saving your reflection.' : 'Posting your reflection.';
        try {
            const { reflection } = await change(previous, previous ? 'edit' : 'reflect', text, previous?.dataset.reflectionVersion);
            const template = document.createElement('template');
            if (typeof reflection !== 'string') throw new Error('The response did not contain your reflection.');
            template.innerHTML = reflection;
            const entry = template.content.firstElementChild;
            if (!entry?.matches('li.reflection-entry')) throw new Error('The response did not contain your reflection.');
            if (previous) {
                const updatedText = entry.querySelector('.reflection-text');
                if (!updatedText || entry.dataset.reflectionDraft === undefined || !entry.dataset.reflectionVersion) {
                    throw new Error('The response did not contain your updated reflection.');
                }
                previous.querySelector('.reflection-text').replaceChildren(...updatedText.childNodes);
                previous.dataset.reflectionDraft = entry.dataset.reflectionDraft;
                previous.dataset.reflectionVersion = entry.dataset.reflectionVersion;
            } else {
                list.prepend(entry);
                showList();
                void startMenu(entry);
            }
            const menu = closeEditor();
            feedback.textContent = previous ? 'Your reflection is updated.' : 'Your reflection is posted.';
            (inline ? menu : feedback)?.focus({ preventScroll: true });
        } catch (error) {
            feedback.textContent = (previous ? 'Could not save your reflection. ' : 'Could not post your reflection. ') + error.message;
            console.error('Quote reflection:', error);
            if (composer) {
                composer.setBusy(false);
                labelInput();
            }
        }
    }

    async function startComposer(entry = null, focus = false) {
        if (inline && editing) {
            feedback.textContent = 'Save or cancel your current edit first.';
            composer?.focus();
            return;
        }
        editing = entry;
        const menu = entry?.querySelector('[data-reflection-menu]');
        if (menu) menu.disabled = true;
        if (inline) {
            entry.querySelector('.reflection-text').after(editor);
            feedback.textContent = '';
        }
        try {
            const helpers = await prepareHelpers('ui.chat.composer');
            const createComposer = await helpers.get('ui.chat.composer');
            title.textContent = entry ? 'Edit your reflection' : 'What did this quote mean to you?';
            editor.hidden = false;
            cancel.hidden = !entry;
            composer = createComposer(editor.querySelector('[data-helper-composer]'), { value: entry?.dataset.reflectionDraft ?? '' }, {
                placeholder: 'Write your reflection…', sendLabel: entry ? 'Save' : 'Post', maxLength: 500, autoGrow: true, maxRows: 10,
                showAttachmentButton: false, submitOnEnter: false, onSend: post,
            });
            labelInput();
            formatting.hidden = false;
            if (focus) composer.focus();
        } catch (error) {
            if (entry) closeEditor()?.focus();
            feedback.textContent = 'The reflection composer could not load. ' + error.message;
            console.error('Quote reflection composer:', error);
        }
    }

    async function confirmReflectionAction(entry, reporting = false) {
        const label = reporting ? 'Report reflection' : 'Delete reflection';
        try {
            const helpers = await prepareHelpers('ui.action.modal');
            const createModal = await helpers.get('ui.action.modal');
            const content = document.createElement('div');
            content.textContent = reporting
                ? 'Send this reflection to a reviewer for inappropriate content?'
                : inline ? 'Delete this reflection and its replies?' : 'Delete this reflection from the quote page?';
            const errorMessage = document.createElement('p');
            errorMessage.setAttribute('role', 'alert');
            content.append(errorMessage);
            let deleted = false;
            let returnFocus;
            const dialog = createModal({
                title: label, content, autoBusy: true,
                actions: [
                    { id: 'cancel', label: 'Cancel', variant: 'ghost' },
                    { id: 'confirm', label, variant: reporting ? 'primary' : 'danger', async onClick() {
                        try {
                            if (reporting) {
                                const result = await change(entry, 'report', undefined, entry.dataset.reportVersion, entry.dataset.reflectionReport);
                                if (!result.reported) throw new Error('The report could not be sent.');
                                feedback.textContent = 'Your report was sent for review.';
                                return true;
                            }
                            const result = await change(entry, 'delete', undefined, entry.dataset.reflectionVersion);
                            if (!result.deleted) throw new Error('The reflection was not deleted.');
                            dropdowns.get(entry)?.destroy();
                            returnFocus = (entry.nextElementSibling ?? entry.previousElementSibling)?.querySelector('[data-reflection-menu]');
                            entry.remove();
                            showList();
                            deleted = true;
                            feedback.textContent = 'Your reflection was deleted.';
                            return true;
                        } catch (error) {
                            errorMessage.textContent = error.message;
                            return false;
                        }
                    } },
                ],
                onClose() {
                    dialog.destroy();
                    if (!deleted) entry.querySelector('[data-reflection-menu]').focus();
                    else if (inline) (returnFocus && !returnFocus.disabled ? returnFocus : feedback).focus({ preventScroll: true });
                    else void startComposer(null, true);
                },
            });
            if (dialog.open() === false) {
                dialog.destroy();
                throw new Error('The confirmation could not open.');
            }
        } catch (error) {
            feedback.textContent = 'Could not open ' + label + '. ' + error.message;
            console.error('Quote reflection:', error);
        }
    }

    async function startMenu(entry) {
        const trigger = entry?.querySelector('[data-reflection-menu]');
        if (!trigger) return;
        try {
            menuComponents ??= Promise.all([
                prepareHelpers('ui.dropdown').then(helpers => helpers.get('ui.dropdown')),
                prepareHelpers('ui.icons').then(helpers => helpers.get('ui.icons')),
            ]);
            const [createDropdown, { createIcon }] = await menuComponents;
            trigger.append(createIcon('actions.more-horizontal', { size: 20, decorative: true }));
            const own = entry.hasAttribute('data-reflection-version');
            const menu = createDropdown(trigger, own ? [
                { id: 'edit', label: 'Edit' },
                { id: 'delete', label: 'Delete', danger: true },
            ] : [{ id: 'report', label: 'Report reflection' }], {
                ariaLabel: 'Reflection actions',
                placement: 'bottom-end',
                onSelect(item) {
                    if (item.id === 'edit') void startComposer(entry, true);
                    if (item.id !== 'edit') void confirmReflectionAction(entry, item.id === 'report');
                },
            });
            dropdowns.set(entry, menu);
            trigger.hidden = false;
        } catch (error) {
            feedback.textContent = 'Reflection actions could not load. ' + error.message;
            console.error('Quote reflection menu:', error);
        }
    }

    for (const entry of list.children) void startMenu(entry);
    if (!editor.hidden) void startComposer();
}

export function mountReflectionInteractions(list, sharedEndpoint) {
    const replyRequests = new WeakMap();
    const threadReads = new WeakMap();
    const endpointFor = entry => entry.dataset.engagementPath ?? sharedEndpoint;

    function setComposerOpen(entry, form, open) {
        form.hidden = !open;
        const reply = entry.querySelector('[data-reflection-reply]');
        if (reply.hasAttribute('aria-expanded')) reply.setAttribute('aria-expanded', String(open));
    }

    function updateThread(entry, { replies, count }) {
        entry.querySelector('[data-thread-replies]').innerHTML = replies;
        const toggle = entry.querySelector('[data-reflection-thread]');
        toggle.dataset.count = count;
        expandThread(entry, toggle.getAttribute('aria-expanded') === 'true');
    }

    function expandThread(entry, expand) {
        const toggle = entry.querySelector('[data-reflection-thread]');
        const panel = entry.querySelector('[data-thread-panel]');
        toggle.setAttribute('aria-expanded', String(expand));
        panel.hidden = !expand;
        const count = Number(toggle.dataset.count);
        const showEmptyThread = toggle.hasAttribute('data-show-empty-thread');
        toggle.hidden = !expand && count === 0 && !showEmptyThread;
        const replyCount = count === 0 && showEmptyThread ? 'View replies' : `${count.toLocaleString('en')} ${count === 1 ? 'reply' : 'replies'}`;
        toggle.textContent = expand ? (showEmptyThread && count ? `Hide ${replyCount}` : 'Hide replies') : replyCount;
    }

    async function loadThread(entry, composing = false) {
        const panel = entry.querySelector('[data-thread-panel]');
        const status = entry.querySelector('[data-thread-status]');
        if (panel.hasAttribute('aria-busy') || entry.querySelector('[data-thread-form]')?.hasAttribute('aria-busy')) return;
        const read = new AbortController();
        threadReads.set(entry, read);
        panel.setAttribute('aria-busy', 'true');
        status.textContent = 'Loading replies…';
        try {
            const url = new URL(endpointFor(entry), location.href);
            url.searchParams.set('reflection_id', entry.dataset.reflectionId);
            const response = await fetch(url, { signal: read.signal });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || 'Could not load replies.');
            if (read.signal.aborted) return;
            updateThread(entry, result);
            status.textContent = !result.count && !composing ? 'No replies yet.' : '';
        } catch (error) {
            if (!read.signal.aborted) status.textContent = error.message;
        } finally {
            threadReads.delete(entry);
            panel.removeAttribute('aria-busy');
        }
    }

    async function openLinkedReflection() {
        const match = /^#(reflection-[a-f0-9]{32})(-reply-\d+)?$/.exec(location.hash);
        const entry = match && document.getElementById(match[1]);
        if (!entry || !list.contains(entry)) return;
        let target = entry;
        if (match[2]) {
            expandThread(entry, true);
            await loadThread(entry);
            if (!list.isConnected || !entry.isConnected) return;
            target = document.getElementById(match[1] + match[2]) ?? entry;
        }
        target.focus({ preventScroll: true });
        target.scrollIntoView({ block: 'start' });
    }

    if (sharedEndpoint) void openLinkedReflection();

    list.addEventListener('click', async event => {
        const button = event.target.closest('[data-reflection-like], [data-reflection-reply], [data-reflection-thread], [data-reply-cancel]');
        if (!button || button.hasAttribute('data-auth')) return;
        const entry = button.closest('[data-reflection-id]');
        const status = entry.querySelector('[data-thread-status]');
        const form = entry.querySelector('[data-thread-form]');
        const id = entry.dataset.reflectionId;
        const endpoint = endpointFor(entry);
        if (button.hasAttribute('data-reflection-like')) {
            if (button.hasAttribute('aria-busy')) return;
            button.setAttribute('aria-busy', 'true');
            status.textContent = '';
            try {
                const action = button.getAttribute('aria-pressed') === 'true' ? 'unlike' : 'like';
                const { liked, count } = await changeQuoteEngagement(endpoint, action, undefined, undefined, id);
                button.setAttribute('aria-pressed', String(liked));
                button.querySelector('[data-like-count]').textContent = count.toLocaleString('en');
            } catch (error) {
                status.textContent = error.message;
            } finally {
                button.removeAttribute('aria-busy');
            }
            return;
        }
        if (button.hasAttribute('data-reply-cancel')) {
            form.reset();
            replyRequests.delete(form);
            setComposerOpen(entry, form, false);
            entry.querySelector('[data-reflection-reply]').focus();
            return;
        }

        const panel = entry.querySelector('[data-thread-panel]');
        const composing = button.hasAttribute('data-reflection-reply');
        if (!composing && !panel.hidden) {
            if (form?.hasAttribute('aria-busy')) return;
            if (form) setComposerOpen(entry, form, false);
            expandThread(entry, false);
            if (button.hidden) entry.querySelector('[data-reflection-reply]').focus();
            return;
        }

        expandThread(entry, true);
        if (composing) {
            setComposerOpen(entry, form, true);
            form.elements.reply.focus();
        }
        await loadThread(entry, composing);
    });

    list.addEventListener('submit', async event => {
        const form = event.target.closest('[data-thread-form]');
        if (!form) return;
        event.preventDefault();
        if (form.hasAttribute('aria-busy')) return;
        const entry = form.closest('[data-reflection-id]');
        const status = entry.querySelector('[data-thread-status]');
        const input = form.elements.reply;
        const draft = input.value.trim();
        if (!draft) {
            status.textContent = 'Write a reply before posting.';
            input.focus();
            return;
        }
        let request = replyRequests.get(form);
        if (request?.draft !== draft) {
            request = { draft, id: crypto.randomUUID().replaceAll('-', '') };
            replyRequests.set(form, request);
        }
        const buttons = form.querySelectorAll('button');
        threadReads.get(entry)?.abort();
        form.setAttribute('aria-busy', 'true');
        input.readOnly = true;
        buttons.forEach(button => { button.disabled = true; });
        status.textContent = 'Posting your reply…';
        try {
            const result = await changeQuoteEngagement(endpointFor(entry), 'reply', draft, undefined, entry.dataset.reflectionId, request.id);
            updateThread(entry, result);
            replyRequests.delete(form);
            form.reset();
            setComposerOpen(entry, form, false);
            status.textContent = 'Your reply is posted.';
            entry.querySelector('[data-reflection-reply]').focus();
        } catch (error) {
            status.textContent = error.message;
            input.focus();
        } finally {
            form.removeAttribute('aria-busy');
            input.readOnly = false;
            buttons.forEach(button => { button.disabled = false; });
        }
    });
}
