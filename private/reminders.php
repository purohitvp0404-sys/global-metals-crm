<?php
function reminderPublicKey(): string {
    $config = PRIVATE_DIR . '/push-config.php';
    return is_file($config) ? (string)((require $config)['publicKey'] ?? '') : '';
}
function approvedPushEndpoint(string $endpoint): bool {
    $parts = parse_url($endpoint);
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user'],$parts['pass']) ||
        isset($parts['user']) || isset($parts['port']) || isset($parts['fragment']) || empty($parts['path'])) return false;
    return (bool)preg_match('/^(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)*push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)$/iD',$parts['host'] ?? '');
}
function remindersPage(): void {
    global $me;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $key = reminderPublicKey();
        header('Content-Type: application/json; charset=UTF-8');
        if (!$key) { http_response_code(503); echo '{"ok":false}'; return; }
        $data = json_decode(value('subscription',4096,true),true);
        $endpoint = $data['endpoint'] ?? null;
        $dh = $data['keys']['p256dh'] ?? null;
        $auth = $data['keys']['auth'] ?? null;
        if (!is_string($endpoint) || !approvedPushEndpoint($endpoint) || !is_string($dh) || !is_string($auth) ||
            !preg_match('/^[A-Za-z0-9_-]{87}$/D',$dh) || !preg_match('/^[A-Za-z0-9_-]{22}$/D',$auth)) {
            http_response_code(422);
            echo '{"ok":false}';
            return;
        }
        $hash = hash('sha256',$endpoint);
        if (param($_POST,'action') === 'disable') query('DELETE FROM push_subscriptions WHERE endpoint_hash=? AND employee_id=?',[$hash,$me['id']]);
        else {
            $setting = json_encode(['endpoint'=>$endpoint,'keys'=>['p256dh'=>$dh,'auth'=>$auth]],JSON_THROW_ON_ERROR);
            // A browser endpoint follows the employee who explicitly enables it on that browser.
            query('INSERT INTO push_subscriptions(employee_id,endpoint_hash,subscription) VALUES (?,?,?) ON DUPLICATE KEY UPDATE employee_id=?,subscription=?',
                [$me['id'],$hash,$setting,$me['id'],$setting]);
        }
        echo '{"ok":true}';
        return;
    }
    $list = rows("SELECT r.*,m.title,m.starts_at FROM reminder_events r JOIN meetings m ON m.id=r.meeting_id AND m.revision=r.revision
        WHERE r.employee_id=? AND m.status='Scheduled' ORDER BY r.created_at DESC LIMIT 100",[$me['id']]);
    headPage('Meeting reminders','meetings');
    if ($key = reminderPublicKey()) {
        echo '<section class="panel"><h2>Notifications on this device</h2><p>On iPhone, add this CRM to your Home Screen and open it there before enabling notifications.</p><form id="push-subscribe" data-key="' . e($key) . '" action="' . e(url('reminders')) . '" method="post">' . csrf() .
            '<div class="actions"><button type="button" data-action="enable">Enable notifications</button><button type="button" data-action="disable" class="quiet">Disable on this device</button></div><p role="status"></p></form></section>';
    } else notice('Device notifications are waiting for server configuration. Server-generated reminders appear here.');
    table(['Meeting','Starts (IST)','Reminder created (IST)','Push'],$list,fn($r)=>[
        linkTo($r['title'],'meeting',['id'=>$r['meeting_id']]),e($r['starts_at']),e($r['created_at']),e($r['push_state'])
    ]);
    endPage();
}
function createReminderEvents(): int {
    return query("INSERT INTO reminder_events(meeting_id,revision,employee_id)
        SELECT m.id,m.revision,p.employee_id FROM meetings m JOIN meeting_participants p ON p.meeting_id=m.id
        JOIN employees e ON e.id=p.employee_id AND e.active=1
        WHERE m.status='Scheduled' AND m.notification_minutes IS NOT NULL AND m.starts_at>=TIMESTAMPADD(MINUTE,-5,NOW())
          AND TIMESTAMPADD(MINUTE,-CAST(m.notification_minutes AS SIGNED),m.starts_at)<=NOW()
        ON DUPLICATE KEY UPDATE revision=reminder_events.revision")->rowCount();
}
function sendPendingReminders(): void {
    $config = PRIVATE_DIR . '/push-config.php';
    if (!is_file($config)) return;
    require_once PRIVATE_DIR . '/vendor/autoload.php';
    $push = new Minishlink\WebPush\WebPush(['VAPID'=>require $config],['TTL'=>300],10,['allow_redirects'=>false]);
    $events = rows("SELECT r.meeting_id,r.revision,r.employee_id FROM reminder_events r
        JOIN meetings m ON m.id=r.meeting_id AND m.revision=r.revision JOIN employees e ON e.id=r.employee_id AND e.active
        WHERE r.push_state='Pending' AND m.status='Scheduled' AND m.starts_at>=TIMESTAMPADD(MINUTE,-5,NOW()) ORDER BY r.created_at LIMIT 100");
    foreach ($events as $event) {
        $identity = [$event['meeting_id'],$event['revision'],$event['employee_id']];
        $where = ' WHERE meeting_id=? AND revision=? AND employee_id=?';
        if (!query("UPDATE reminder_events SET push_state='Claimed'" . $where . " AND push_state='Pending'",$identity)->rowCount()) continue;
        $sent = false;
        foreach (rows('SELECT id,subscription FROM push_subscriptions WHERE employee_id=?',[$event['employee_id']]) as $subscription) {
            try {
                $data = json_decode($subscription['subscription'],true,512,JSON_THROW_ON_ERROR);
                if (!approvedPushEndpoint($data['endpoint'])) continue;
                $report = $push->sendOneNotification(Minishlink\WebPush\Subscription::create($data),
                    json_encode(['meeting'=>(int)$event['meeting_id']],JSON_THROW_ON_ERROR));
                $sent = $sent || $report->isSuccess();
                if ($report->isSubscriptionExpired()) query('DELETE FROM push_subscriptions WHERE id=? AND employee_id=?',[$subscription['id'],$event['employee_id']]);
            } catch (Throwable) { error_log('CRM push notification attempt failed.'); }
        }
        query('UPDATE reminder_events SET push_state=?' . $where,[$sent ? 'Sent' : 'Failed',...$identity]);
    }
}
