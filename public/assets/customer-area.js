export async function mountNotificationTimeline(host, uiLoader) {
    const fallback = host.nextElementSibling;
    const [createTimeline, { createIcon }] = await Promise.all([
        uiLoader.get('ui.timeline'), uiLoader.get('ui.icons'),
    ]);
    const items = Array.from(fallback.querySelectorAll('[data-notification-id]'), row => {
        const action = row.querySelector('.customer-notification-destination');
        const icon = row.querySelector('[data-notification-icon]');
        const unread = row.hasAttribute('data-unread');
        return {
            id: row.dataset.notificationId,
            title: row.querySelector('[data-notification-title]').textContent,
            description: row.querySelector('.customer-notification-context').textContent,
            timestamp: row.querySelector('time').dateTime,
            iconHtml: createIcon(icon.dataset.notificationIcon, { size: 17, decorative: true }).outerHTML,
            className: unread ? 'customer-timeline-unread' : '',
            meta: unread ? ['Unread'] : [],
            destination: action.form ?? action,
        };
    });
    createTimeline(host, items, {
        className: 'customer-notification-timeline', ariaLabel: 'Notifications', density: 'compact', timeZone: 'UTC',
        mountItemContent(content, item) {
            content.append(item.destination.cloneNode(true));
        },
    });
    fallback.hidden = true;
    host.hidden = false;
}
