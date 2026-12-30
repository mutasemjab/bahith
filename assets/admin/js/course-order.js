(() => {
    const units = document.getElementById('course-units');
    const status = document.getElementById('content-order-status');
    const toggle = document.getElementById('toggle-unit-details');
    let hideStatus;
    let saving = false;

    toggle?.addEventListener('click', () => {
        const collapsed = toggle.getAttribute('aria-expanded') === 'true';
        for (const unit of units.children) unit.classList.toggle('unit-collapsed', collapsed);
        toggle.setAttribute('aria-expanded', String(!collapsed));
        toggle.firstElementChild.hidden = collapsed;
        toggle.lastElementChild.hidden = !collapsed;
    });

    function showStatus(state) {
        clearTimeout(hideStatus);
        status.textContent = status.dataset[state];
        status.dataset.state = state;
        status.hidden = false;
        if (state !== 'saving') {
            hideStatus = setTimeout(() => status.hidden = true, state === 'saved' ? 2200 : 10000);
        }
    }

    function renumber(items) {
        items.forEach((item, index) => {
            item.querySelector('[data-position]').textContent = index + 1;
        });
    }

    function enableOrdering(list, handle) {
        if (list.children.length < 2) return;

        // Keep the actual nodes so a failed save preserves any open edit forms.
        let saved = Array.from(list.children);
        const itemId = item => item.dataset.id;

        async function saveOrder() {
            const next = Array.from(list.children);
            if (next.every((item, i) => item === saved[i])) return;

            saving = true;
            units.setAttribute('aria-busy', 'true');
            renumber(next);
            showStatus('saving');
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            let response;
            try {
                response = await fetch(units.dataset.saveUrl, {
                    method: 'PUT',
                    signal: controller.signal,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        unit_id: list.dataset.unitId,
                        previous_order: saved.map(itemId).join(','),
                        ids: next.map(itemId),
                    }),
                });
                if (response.status !== 204) throw new Error('Order not saved');
                saved = next;
                showStatus('saved');
            } catch {
                list.append(...saved);
                renumber(saved);
                showStatus(response?.status === 409 ? 'conflict' : 'error');
            } finally {
                clearTimeout(timeout);
                saving = false;
                units.removeAttribute('aria-busy');
            }
        }

        new Sortable(list, {
            handle,
            direction: 'vertical',
            animation: 150,
            fallbackOnBody: true,
            ghostClass: 'order-placeholder',
            filter: () => saving,
            preventOnFilter: false,
            onEnd: saveOrder,
        });

        list.addEventListener('keydown', event => {
            if (!event.target.matches(handle) || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            if (saving || Sortable.active) return;

            const item = event.target.closest('[data-id]');
            const up = event.key === 'ArrowUp';
            const neighbor = up ? item.previousElementSibling : item.nextElementSibling;
            if (!neighbor) return;
            list.insertBefore(item, up ? neighbor : neighbor.nextElementSibling);
            event.target.focus();
            saveOrder();
        });
    }

    enableOrdering(units, '.unit-handle');
    units.querySelectorAll('.course-lessons').forEach(list => enableOrdering(list, '.lesson-handle'));
})();
