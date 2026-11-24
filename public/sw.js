'use strict';
self.addEventListener('push', event => {
    let meeting = 0;
    try { meeting = Number(event.data.json().meeting); } catch {}
    event.waitUntil(self.registration.showNotification('Global Metals CRM', {
        body: 'You have an upcoming meeting. Sign in for details.',
        icon: 'assets/icon-192.png',
        data: { meeting: Number.isSafeInteger(meeting) && meeting > 0 ? meeting : 0 },
        tag: 'gm-meeting-' + meeting,
    }));
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    const meeting = event.notification.data?.meeting;
    const route = meeting ? '?page=meeting&id=' + meeting : '?page=reminders';
    event.waitUntil(clients.openWindow(new URL('index.php' + route, self.registration.scope).href));
});
