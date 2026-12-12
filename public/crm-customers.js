async function loadCustomers(container) {
    try {
        const response = await fetch(container.dataset.endpoint, { headers: { Accept: 'application/json' } });
        if (!response.ok) return;

        const { data } = await response.json();
        if (!Array.isArray(data)) return;

        const currentList = container.querySelector('.customer-list');
        if (data.length === 0) {
            const empty = document.createElement('p');
            empty.textContent = 'هنوز مشتری قابل نمایش نیست.';
            // Preserve a previous-page link if the current page became empty.
            if (currentList) currentList.replaceWith(empty);
            return;
        }

        const list = document.createElement('ul');
        list.className = 'panel customer-list';

        for (const customer of data) {
            const item = document.createElement('li');
            const link = document.createElement('a');
            const owner = document.createElement('span');

            link.href = customer.url;
            link.textContent = customer.display_name;
            owner.textContent = customer.assigned_to ?? 'بدون مسئول';
            item.append(link, owner);
            list.append(item);
        }

        if (currentList) currentList.replaceWith(list);
        else container.querySelector('p')?.replaceWith(list);
    } catch {
        // The authorized server-rendered list is available if the request fails.
    }
}

const customers = document.querySelector('#crm-customers');
if (customers) loadCustomers(customers);
