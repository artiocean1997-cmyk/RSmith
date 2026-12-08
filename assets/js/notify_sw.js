/* Minimal SW — enables reliable OS notifications from Ocean CRM */
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var url = (event.notification && event.notification.data && event.notification.data.url) || '/';
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
            for (var i = 0; i < list.length; i++) {
                var client = list[i];
                if (client.url && 'focus' in client) {
                    client.focus();
                    if (url && 'navigate' in client) {
                        return client.navigate(url);
                    }
                    return client;
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(url);
            }
        })
    );
});
