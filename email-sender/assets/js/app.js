(() => {
    'use strict';

    const form = document.getElementById('composeForm');
    if (!form) {
        return;
    }

    const byId = (id) => document.getElementById(id);

    const recipientsEl = byId('recipients');
    const addButton = byId('addRecipient');
    const sendButton = byId('sendButton');
    const clearButton = byId('clearForm');
    const csrfInput = byId('csrfToken');
    const subjectInput = byId('subject');
    const messageInput = byId('message');
    const subjectHelp = byId('subjectHelp');
    const messageHelp = byId('messageHelp');
    const subjectCounter = byId('subjectCounter');
    const messageCounter = byId('messageCounter');
    const formAlert = byId('formAlert');
    const formAlertText = byId('formAlertText');
    const recipientCount = byId('recipientCount');
    const recipientLimitNote = byId('recipientLimitNote');
    const queueList = byId('queueList');
    const queueEmpty = byId('queueEmpty');
    const queueCount = byId('queueCount');
    const queueCountLabel = byId('queueCountLabel');
    const sendProgress = byId('sendProgress');
    const sendProgressText = byId('sendProgressText');
    const sendNote = byId('sendNote');

    const report = byId('report');
    const reportEmpty = byId('reportEmpty');
    const reportBody = byId('reportBody');
    const reportRows = byId('reportRows');
    const reportNotice = byId('reportNotice');
    const reportNoticeText = byId('reportNoticeText');
    const reportNoticeIcon = byId('reportNoticeIcon');
    const reportTime = byId('reportTime');
    const reportTitle = byId('reportTitle');
    const statTotal = byId('statTotal');
    const statSubmitted = byId('statSubmitted');
    const statFailed = byId('statFailed');

    const sendDialog = byId('sendDialog');
    const sendDialogTitle = byId('sendDialogTitle');
    const confirmSend = byId('confirmSend');
    const confirmCount = byId('confirmCount');
    const confirmSubject = byId('confirmSubject');
    const clearDialog = byId('clearDialog');
    const confirmClear = byId('confirmClear');
    const newBatchButton = byId('newBatchButton');

    const recipientTemplate = byId('recipientTemplate');
    const queueRowTemplate = byId('queueRowTemplate');
    const reportRowTemplate = byId('reportRowTemplate');

    const MESSAGE_HELP = 'Plain text. Line breaks are kept and HTML is not rendered.';
    const EMAIL_PATTERN = /^[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+$/;

    const config = {
        maxRecipients: toInt(form.dataset.maxRecipients, 25),
        subjectMax: toInt(form.dataset.subjectMax, 200),
        messageMax: toInt(form.dataset.messageMax, 10000),
        smtpReady: form.dataset.smtpReady === '1',
    };

    let nextRecipientId = 3;
    let sending = false;
    let subjectTouched = false;
    let messageTouched = false;
    let lastResults = null;
    let reportFocusPending = false;

    function toInt(value, fallback) {
        const number = Number.parseInt(value ?? '', 10);
        return Number.isFinite(number) && number > 0 ? number : fallback;
    }

    function plural(count, one, many) {
        return count === 1 ? one : many;
    }

    function reduceMotion() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    function rows() {
        return Array.from(recipientsEl.querySelectorAll('[data-recipient]'));
    }

    function rowInput(row) {
        return row.querySelector('.recipient__input');
    }

    function rowHelp(row) {
        return row.querySelector('[data-recipient-help]');
    }

    function rowRemove(row) {
        return row.querySelector('[data-remove-recipient]');
    }

    function collect() {
        return rows().map((row, index) => ({
            row,
            index,
            input: rowInput(row),
            value: rowInput(row).value.trim(),
        }));
    }

    function setRowError(row, message) {
        const input = rowInput(row);
        const help = rowHelp(row);

        help.textContent = message;
        help.classList.toggle('is-error', message !== '');
        row.classList.toggle('is-invalid', message !== '');
        input.setAttribute('aria-describedby', help.id);

        if (message !== '') {
            input.setAttribute('aria-invalid', 'true');
        } else {
            input.removeAttribute('aria-invalid');
        }
    }

    function setFieldError(input, help, message, defaultHelp) {
        help.textContent = message || defaultHelp || '';
        help.classList.toggle('is-error', message !== '');

        if (message !== '') {
            input.setAttribute('aria-invalid', 'true');
        } else {
            input.removeAttribute('aria-invalid');
        }
    }

    function setFormAlert(message) {
        if (!message) {
            formAlert.hidden = true;
            formAlertText.textContent = '';
            return;
        }

        formAlertText.textContent = message;
        formAlert.hidden = false;
    }

    function revealFormAlert() {
        formAlert.scrollIntoView({ behavior: reduceMotion() ? 'auto' : 'smooth', block: 'center' });
    }

    function emailError(value, seen) {
        if (value === '') {
            return '';
        }

        if (value.length > 254) {
            return 'Email addresses can be at most 254 characters.';
        }

        if (/\s/.test(value) || !EMAIL_PATTERN.test(value)) {
            return 'Enter a valid email address, such as name@example.com.';
        }

        const key = value.toLowerCase();
        if (seen.has(key)) {
            return 'This address is already in the list.';
        }

        seen.add(key);
        return '';
    }

    function validateRecipients(showAll) {
        const seen = new Set();
        let firstInvalid = null;
        let validCount = 0;

        for (const item of collect()) {
            const error = emailError(item.value, seen);
            const shouldShow = showAll || item.input.dataset.touched === 'true';

            if (item.value !== '' && error === '') {
                validCount += 1;
            }

            if (shouldShow) {
                setRowError(item.row, error);
            }

            if (error !== '' && firstInvalid === null) {
                firstInvalid = item.input;
            }
        }

        return { firstInvalid, validCount };
    }

    function validateSubject(show) {
        const value = subjectInput.value.trim();
        let error = '';

        if (value === '') {
            error = 'Add a subject.';
        } else if ([...value].length > config.subjectMax) {
            error = `The subject can be at most ${config.subjectMax} characters.`;
        }

        if (show || subjectTouched) {
            setFieldError(subjectInput, subjectHelp, error, '');
        }

        return error;
    }

    function validateMessage(show) {
        const value = messageInput.value;
        let error = '';

        if (value.trim() === '') {
            error = 'Write a message.';
        } else if ([...value].length > config.messageMax) {
            error = `The message can be at most ${config.messageMax.toLocaleString()} characters.`;
        }

        if (show || messageTouched) {
            setFieldError(messageInput, messageHelp, error, MESSAGE_HELP);
        }

        return error;
    }

    function validateAll(showAll) {
        const recipients = validateRecipients(showAll);
        const subjectError = validateSubject(showAll);
        const messageError = validateMessage(showAll);

        let message = '';
        let firstInvalid = recipients.firstInvalid;

        if (recipients.validCount === 0) {
            message = 'Add at least one recipient.';
            if (firstInvalid === null) {
                firstInvalid = rowInput(rows()[0]);
            }
        } else if (recipients.firstInvalid !== null || subjectError !== '' || messageError !== '') {
            message = 'Fix the highlighted fields and try again.';
        }

        if (firstInvalid === null && subjectError !== '') {
            firstInvalid = subjectInput;
        }
        if (firstInvalid === null && messageError !== '') {
            firstInvalid = messageInput;
        }

        return { ok: message === '', message, firstInvalid };
    }

    function updateCounters() {
        subjectCounter.textContent = `${[...subjectInput.value].length} / ${config.subjectMax}`;
        messageCounter.textContent = `${[...messageInput.value].length} / ${config.messageMax.toLocaleString()}`;
    }

    function renumber() {
        const allRows = rows();
        const filled = allRows.filter((row) => rowInput(row).value.trim() !== '').length;

        allRows.forEach((row, index) => {
            const number = index + 1;
            const input = rowInput(row);
            const label = row.querySelector('[data-recipient-label]');
            const remove = rowRemove(row);

            label.textContent = `Recipient ${number}`;
            label.setAttribute('for', input.id);
            remove.setAttribute('aria-label', `Remove recipient ${number}`);
            remove.hidden = allRows.length <= 2;
            remove.disabled = sending;
        });

        recipientCount.textContent = filled === 0
            ? '0 addresses'
            : `${filled} ${plural(filled, 'address', 'addresses')}`;

        addButton.disabled = sending || allRows.length >= config.maxRecipients;
        recipientLimitNote.textContent = allRows.length >= config.maxRecipients
            ? `${config.maxRecipients} is the limit for one batch.`
            : `Up to ${config.maxRecipients} recipients per batch.`;
    }

    function updateQueue() {
        const items = collect().filter((item) => item.value !== '');
        const seen = new Set();
        let ready = 0;

        queueList.replaceChildren();

        for (const item of items) {
            const error = emailError(item.value, seen);
            const node = queueRowTemplate.content.firstElementChild.cloneNode(true);
            const address = node.querySelector('[data-queue-address]');
            const status = node.querySelector('[data-queue-status]');

            if (error === '') {
                ready += 1;
            }

            address.textContent = item.value;
            node.dataset.email = item.value;

            let label = 'Ready';
            let modifier = 'ready';

            if (error !== '') {
                label = error.startsWith('This address') ? 'Duplicate' : 'Check address';
                modifier = 'check';
            } else if (sending) {
                label = 'In flight';
                modifier = 'sending';
            } else if (lastResults !== null) {
                const result = lastResults.find(
                    (entry) => String(entry.email ?? '').toLowerCase() === item.value.toLowerCase()
                );

                if (result) {
                    label = result.ok ? 'Submitted' : 'Failed';
                    modifier = result.ok ? 'submitted' : 'failed';
                }
            }

            status.textContent = label;
            status.className = `queue__status queue__status--${modifier}`;
            queueList.append(node);
        }

        queueEmpty.hidden = items.length > 0;
        queueList.hidden = items.length === 0;
        queueCount.textContent = String(ready);
        queueCountLabel.textContent = sending ? 'in flight' : (lastResults !== null ? 'processed' : 'ready');
    }

    function createRecipientRow(value = '', focus = false) {
        const node = recipientTemplate.content.firstElementChild.cloneNode(true);
        const id = `recipient-${nextRecipientId++}`;
        const input = node.querySelector('.recipient__input');
        const help = node.querySelector('[data-recipient-help]');

        input.id = id;
        input.value = value;
        help.id = `${id}-help`;
        input.setAttribute('aria-describedby', help.id);

        recipientsEl.append(node);
        renumber();
        updateQueue();

        if (focus) {
            input.focus();
        }

        return input;
    }

    function addRecipient() {
        if (sending || rows().length >= config.maxRecipients) {
            return;
        }

        lastResults = null;
        setFormAlert('');
        createRecipientRow('', true);
    }

    function resetForm() {
        recipientsEl.replaceChildren();
        nextRecipientId = 3;

        for (let index = 0; index < 2; index += 1) {
            createRecipientRow();
        }

        subjectInput.value = '';
        messageInput.value = '';
        subjectTouched = false;
        messageTouched = false;
        lastResults = null;

        setFieldError(subjectInput, subjectHelp, '', '');
        setFieldError(messageInput, messageHelp, '', MESSAGE_HELP);
        setFormAlert('');
        updateCounters();
        renumber();
        updateQueue();

        subjectInput.focus();
        document.getElementById('compose').scrollIntoView({
            behavior: reduceMotion() ? 'auto' : 'smooth',
            block: 'start',
        });
    }

    function formIsDirty() {
        return collect().some((item) => item.value !== '')
            || subjectInput.value.trim() !== ''
            || messageInput.value.trim() !== '';
    }

    function openClearDialog() {
        if (!formIsDirty()) {
            resetForm();
            return;
        }

        if (typeof clearDialog.showModal === 'function') {
            clearDialog.showModal();
            confirmClear.focus();
        } else {
            resetForm();
        }
    }

    function setLoading(loading) {
        form.setAttribute('aria-busy', loading ? 'true' : 'false');
        sendButton.disabled = loading || !config.smtpReady;
        sendButton.classList.toggle('is-loading', loading);
        sendButton.querySelector('.btn__label').textContent = loading ? 'Sending…' : 'Send emails';

        addButton.disabled = loading || rows().length >= config.maxRecipients;
        clearButton.disabled = loading;

        recipientsEl.querySelectorAll('[data-remove-recipient]').forEach((button) => {
            button.disabled = loading;
        });

        [subjectInput, messageInput, ...rows().map(rowInput)].forEach((input) => {
            input.readOnly = loading;
        });

        sendNote.hidden = loading;
        sendProgress.hidden = !loading;
    }

    function formatCompletedAt(value) {
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return '';
        }

        const formatted = new Intl.DateTimeFormat(undefined, {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(date);

        return `Completed ${formatted}`;
    }

    function renderReport(payload) {
        const summary = payload.summary ?? { total: 0, submitted: 0, failed: 0 };
        const results = Array.isArray(payload.results) ? payload.results : [];
        const failed = Number(summary.failed ?? 0);
        const submitted = Number(summary.submitted ?? 0);

        statTotal.textContent = String(summary.total ?? results.length);
        statSubmitted.textContent = String(submitted);
        statFailed.textContent = String(failed);

        reportEmpty.hidden = true;
        reportBody.hidden = false;
        reportNotice.hidden = false;
        reportNotice.className = 'notice';

        if (failed === 0) {
            reportNotice.classList.add('notice--success');
            reportNoticeIcon.setAttribute('href', '#icon-check');
        } else if (submitted === 0) {
            reportNotice.classList.add('notice--error');
            reportNoticeIcon.setAttribute('href', '#icon-alert');
        } else {
            reportNotice.classList.add('notice--warning');
            reportNoticeIcon.setAttribute('href', '#icon-alert');
        }

        reportNoticeText.textContent = String(payload.message ?? 'The batch was processed.');
        reportTime.textContent = formatCompletedAt(String(payload.completed_at ?? ''));
        reportRows.replaceChildren();

        for (const result of results) {
            const node = reportRowTemplate.content.firstElementChild.cloneNode(true);
            const email = node.querySelector('[data-report-email]');
            const status = node.querySelector('[data-report-status]');
            const statusText = node.querySelector('[data-report-status-text]');
            const icon = node.querySelector('[data-report-icon]');
            const detail = node.querySelector('[data-report-detail]');
            const ok = result.ok === true;

            email.textContent = String(result.email ?? '');
            statusText.textContent = ok ? 'Submitted' : 'Failed';
            status.classList.add(ok ? 'status--submitted' : 'status--failed');
            icon.setAttribute('href', ok ? '#icon-check' : '#icon-alert');
            detail.textContent = String(result.reason ?? '');
            reportRows.append(node);
        }

        reportFocusPending = true;
    }

    function applyServerErrors(errors) {
        const allRows = rows();
        let firstInvalid = null;

        for (const [key, value] of Object.entries(errors)) {
            const message = String(value);

            if (key === 'subject') {
                subjectTouched = true;
                setFieldError(subjectInput, subjectHelp, message, '');
                if (firstInvalid === null) {
                    firstInvalid = subjectInput;
                }
                continue;
            }

            if (key === 'message') {
                messageTouched = true;
                setFieldError(messageInput, messageHelp, message, MESSAGE_HELP);
                if (firstInvalid === null) {
                    firstInvalid = messageInput;
                }
                continue;
            }

            if (/^\d+$/.test(key)) {
                const row = allRows[Number(key)];
                if (row) {
                    setRowError(row, message);
                    if (firstInvalid === null) {
                        firstInvalid = rowInput(row);
                    }
                }
                continue;
            }

            if (firstInvalid === null) {
                firstInvalid = rowInput(allRows[0]);
            }
        }

        if (firstInvalid !== null) {
            firstInvalid.focus();
        }
    }

    async function sendBatch() {
        if (sending) {
            return;
        }

        const filled = collect().filter((item) => item.value !== '');
        if (filled.length === 0) {
            return;
        }

        sending = true;
        lastResults = null;
        setFormAlert('');
        setLoading(true);
        updateQueue();
        sendProgressText.textContent = `Submitting ${filled.length} ${plural(filled.length, 'email', 'emails')} through SMTP. Keep this tab open.`;

        const body = new FormData(form);

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            const raw = await response.text();
            let payload = null;

            try {
                payload = JSON.parse(raw);
            } catch (error) {
                payload = null;
            }

            if (payload === null || typeof payload !== 'object') {
                throw new Error('The server returned an unexpected response. Check the PHP error log and try again.');
            }

            if (response.status === 422 && payload.errors) {
                applyServerErrors(payload.errors);
                setFormAlert(String(payload.message ?? 'Fix the highlighted fields and try again.'));
                revealFormAlert();
                return;
            }

            if (!response.ok || payload.ok !== true) {
                setFormAlert(String(payload.message ?? 'The batch could not be sent. Try again.'));
                revealFormAlert();
                return;
            }

            if (typeof payload.csrf_token === 'string' && payload.csrf_token !== '') {
                csrfInput.value = payload.csrf_token;
            }

            lastResults = Array.isArray(payload.results) ? payload.results : [];
            renderReport(payload);
        } catch (error) {
            const message = error instanceof Error && /fetch|network|load failed/i.test(error.message)
                ? 'Could not reach the server. Check that the PHP server is running and try again.'
                : (error instanceof Error ? error.message : 'Could not reach the server. Try again.');

            setFormAlert(message);
            revealFormAlert();
        } finally {
            sending = false;
            setLoading(false);
            updateQueue();

            if (reportFocusPending) {
                reportFocusPending = false;
                reportTitle.focus({ preventScroll: true });
                report.scrollIntoView({
                    behavior: reduceMotion() ? 'auto' : 'smooth',
                    block: 'start',
                });
            }
        }
    }

    // Recipient events.
    addButton.addEventListener('click', addRecipient);

    recipientsEl.addEventListener('input', (event) => {
        const input = event.target.closest('.recipient__input');
        if (!input) {
            return;
        }

        input.dataset.touched = 'true';
        lastResults = null;
        setFormAlert('');
        validateRecipients(false);
        updateQueue();
        renumber();
    });

    recipientsEl.addEventListener('focusout', (event) => {
        const input = event.target.closest('.recipient__input');
        if (!input) {
            return;
        }

        input.dataset.touched = 'true';
        validateRecipients(false);
        updateQueue();
    });

    recipientsEl.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-recipient]');
        if (!button || sending) {
            return;
        }

        const allRows = rows();
        if (allRows.length <= 2) {
            return;
        }

        const row = button.closest('[data-recipient]');
        const index = allRows.indexOf(row);
        row.remove();
        lastResults = null;
        setFormAlert('');
        validateRecipients(false);
        renumber();
        updateQueue();

        const remaining = rows();
        const target = remaining[Math.max(0, index - 1)] ?? remaining[0];
        if (target) {
            rowInput(target).focus();
        }
    });

    recipientsEl.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.target.closest('.recipient__input')) {
            return;
        }

        event.preventDefault();
        if (rows().length < config.maxRecipients) {
            addRecipient();
        }
    });

    // Subject and message events.
    subjectInput.addEventListener('input', () => {
        updateCounters();
        lastResults = null;
        setFormAlert('');
        if (subjectTouched) {
            validateSubject(false);
        }
    });

    subjectInput.addEventListener('blur', () => {
        subjectTouched = true;
        validateSubject(false);
    });

    messageInput.addEventListener('input', () => {
        updateCounters();
        lastResults = null;
        setFormAlert('');
        if (messageTouched) {
            validateMessage(false);
        }
    });

    messageInput.addEventListener('blur', () => {
        messageTouched = true;
        validateMessage(false);
    });

    // Submit and dialogs.
    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (sending) {
            return;
        }

        if (!config.smtpReady) {
            setFormAlert('SMTP is not configured. Add your mail credentials to .env and restart the server.');
            revealFormAlert();
            if (typeof byId('setupDialog').showModal === 'function') {
                byId('setupDialog').showModal();
            }
            return;
        }

        const validation = validateAll(true);
        if (!validation.ok) {
            setFormAlert(validation.message);
            if (validation.firstInvalid !== null) {
                validation.firstInvalid.focus();
            }
            return;
        }

        const filled = collect().filter((item) => item.value !== '');
        sendDialogTitle.textContent = `Send ${filled.length} ${plural(filled.length, 'email', 'emails')}?`;
        confirmCount.textContent = String(filled.length);
        confirmSubject.textContent = subjectInput.value.trim();

        if (typeof sendDialog.showModal === 'function') {
            sendDialog.showModal();
            confirmSend.focus();
        } else {
            sendBatch();
        }
    });

    confirmSend.addEventListener('click', () => {
        if (sending) {
            return;
        }

        sendDialog.close();
        sendBatch();
    });

    clearButton.addEventListener('click', openClearDialog);

    confirmClear.addEventListener('click', () => {
        clearDialog.close();
        resetForm();
    });

    newBatchButton.addEventListener('click', openClearDialog);

    document.querySelectorAll('[data-open-dialog]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = byId(button.dataset.openDialog);
            if (dialog && !dialog.open && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
        });
    });

    document.querySelectorAll('[data-close-dialog]').forEach((button) => {
        button.addEventListener('click', () => {
            const dialog = button.closest('dialog');
            if (dialog) {
                dialog.close();
            }
        });
    });

    document.querySelectorAll('dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            if (event.target !== dialog) {
                return;
            }

            const rect = dialog.getBoundingClientRect();
            const inside = event.clientX >= rect.left
                && event.clientX <= rect.right
                && event.clientY >= rect.top
                && event.clientY <= rect.bottom;

            if (!inside) {
                dialog.close();
            }
        });
    });

    window.addEventListener('beforeunload', (event) => {
        if (!sending) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    });

    // Initial state.
    updateCounters();
    renumber();
    updateQueue();
})();
