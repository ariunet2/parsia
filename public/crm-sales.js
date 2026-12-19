(() => {
    'use strict';

    document.querySelectorAll('[data-auto-submit]').forEach((select) => {
        select.addEventListener('change', () => select.form?.requestSubmit());
    });

    document.querySelectorAll('[data-opportunity-status]').forEach((status) => {
        const syncClosureFields = () => {
            status.form?.querySelectorAll('[data-closure-field]').forEach((field) => {
                const isRequired = status.value === field.dataset.closureField;
                field.hidden = field.dataset.closureField === 'lost' && !isRequired;
                const control = field.querySelector('textarea, input');
                if (control) control.required = isRequired;
            });
        };
        status.addEventListener('change', syncClosureFields);
        syncClosureFields();
    });

    document.querySelectorAll('[data-product-fields]').forEach((container) => {
        const syncProducts = () => {
            const rows = [...container.querySelectorAll('.product-row')];
            rows.forEach((row, index) => {
                const input = row.querySelector('input[name="products[]"]');
                const label = row.querySelector('label');
                const remove = row.querySelector('[data-remove-product]');
                if (input) {
                    input.required = index === 0;
                    input.id = `opportunity-product-${index}`;
                }
                if (label) {
                    label.htmlFor = `opportunity-product-${index}`;
                    label.textContent = `نام محصول ${index + 1}`;
                }
                if (remove) remove.setAttribute('aria-label', `حذف محصول ${index + 1}`);
            });
        };
        container.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-remove-product]');
            if (remove) {
                if (container.querySelectorAll('.product-row').length > 1) remove.closest('.product-row').remove();
                syncProducts();
            }
        });
        const addButton = container.parentElement.querySelector('[data-add-product]');
        addButton?.addEventListener('click', () => {
            const row = document.createElement('div');
            row.className = 'product-row';
            const input = document.createElement('input');
            input.name = 'products[]';
            input.maxLength = 160;
            input.placeholder = 'نام محصول';
            const remove = document.createElement('button');
            remove.className = 'button--quiet';
            remove.type = 'button';
            remove.dataset.removeProduct = '';
            remove.textContent = 'حذف';
            row.append(input, remove);
            container.append(row);
            syncProducts();
            input.focus();
        });
        syncProducts();
    });

    document.querySelectorAll('[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    document.querySelectorAll('#opportunity-pipeline').forEach((pipeline) => {
        const stage = pipeline.form?.querySelector('#opportunity-stage');
        if (!stage) return;
        const selectedStage = stage.value;
        const syncStages = () => {
            let choices = [];
            try { choices = JSON.parse(pipeline.selectedOptions[0]?.dataset.stages || '[]'); } catch (_) { choices = []; }
            stage.replaceChildren(...choices.map((item) => {
                const option = document.createElement('option');
                option.value = item.id;
                option.textContent = item.name;
                return option;
            }));
            if (choices.some((item) => String(item.id) === String(selectedStage))) stage.value = selectedStage;
        };
        pipeline.addEventListener('change', syncStages);
        syncStages();
    });

    document.querySelectorAll('[data-open-dialog]').forEach((button) => {
        button.addEventListener('click', () => document.getElementById(button.dataset.openDialog)?.showModal());
    });
    document.querySelectorAll('dialog.pp-dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
        if (dialog.hasAttribute('data-open-on-load')) dialog.showModal();
    });

    let draggedCard = null;
    document.querySelectorAll('[data-opportunity-card]').forEach((card) => {
        if (!card.querySelector('[data-move-form]')) return;
        card.draggable = true;
        card.addEventListener('dragstart', (event) => {
            draggedCard = card;
            card.classList.add('is-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.opportunityId || '');
        });
        card.addEventListener('dragend', () => {
            card.classList.remove('is-dragging');
            document.querySelectorAll('.pipeline-column.is-drop-target').forEach((column) => column.classList.remove('is-drop-target'));
            draggedCard = null;
        });
    });
    document.querySelectorAll('.pipeline-column[data-stage-id]').forEach((column) => {
        column.addEventListener('dragover', (event) => {
            if (!draggedCard) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            column.classList.add('is-drop-target');
        });
        column.addEventListener('dragleave', (event) => {
            if (!column.contains(event.relatedTarget)) column.classList.remove('is-drop-target');
        });
        column.addEventListener('drop', (event) => {
            if (!draggedCard) return;
            event.preventDefault();
            const form = draggedCard.querySelector('[data-move-form]');
            const select = form?.querySelector('[name="sales_stage_id"]');
            if (!select || ![...select.options].some((option) => option.value === column.dataset.stageId)) return;
            select.value = column.dataset.stageId;
            form.requestSubmit();
        });
    });
})();
