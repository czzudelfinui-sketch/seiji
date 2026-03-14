<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db_connect.php';

$userId = $_SESSION['user_id'];
$fullName = $_SESSION['full_name'];
$initials = strtoupper(substr($fullName, 0, 1));

$stmt = $pdo->prepare("SELECT avatar_url, biometric_enabled FROM users WHERE id = ?");
$stmt->execute([$userId]);
$userData = $stmt->fetch();
$userAvatar = $userData['avatar_url'];

$cardStmt = $pdo->prepare("SELECT card_uid FROM rfid_cards WHERE user_id = ? AND status = 'active' LIMIT 1");
$cardStmt->execute([$userId]);
$cardUid = $cardStmt->fetchColumn();

$statusStmt = $pdo->query("SELECT status FROM devices WHERE device_name = 'Main Door Lock' LIMIT 1");
$currentStatus = $statusStmt->fetchColumn() ?: 'Locked';

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'overview';

if (isset($_POST['clear_notifications'])) {
    $pdo->prepare("DELETE FROM lock_logs WHERE user_id = ?")->execute([$userId]);
    header("Location: user_dashboard.php?tab=notifications");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ShieldNet</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="icon" href="assets/2.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        const savedTheme = localStorage.getItem('shieldnet-theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('sw.js');
            });
        }
    </script>
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#6A1BFF">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="sidebar-logo">
                <img src="assets/1-removebg-preview.png" alt="ShieldNet Logo">
                <span>SHIELDNET</span>
            </div>
            <nav class="sidebar-menu">
                <li class="menu-item"><a href="?tab=overview" class="menu-link <?php echo $tab == 'overview' ? 'active' : ''; ?>"><i class="fas fa-home"></i> <span>Overview</span></a></li>
                <li class="menu-item"><a href="?tab=history" class="menu-link <?php echo $tab == 'history' ? 'active' : ''; ?>"><i class="fas fa-clock"></i> <span>History</span></a></li>
                <li class="menu-item"><a href="?tab=notifications" class="menu-link <?php echo $tab == 'notifications' ? 'active' : ''; ?>"><i class="fas fa-bell"></i> <span>Alerts</span></a></li>
                <li class="menu-item"><a href="?tab=settings" class="menu-link <?php echo $tab == 'settings' ? 'active' : ''; ?>"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            </nav>
            <div class="sidebar-footer">
                <a href="logout.php" class="menu-link logout-link"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
            </div>
        </aside>

        <main class="main-content page-transition">
            <header class="header-top">
                <div class="header-title">
                    <p style="color: var(--text-muted); font-size: 14px; font-weight: 500;">Welcome back,</p>
                    <h1><?php echo htmlspecialchars($fullName); ?></h1>
                </div>
                <div class="user-profile">
                    <div class="user-avatar" <?php if ($userAvatar) echo "style='background-image: url($userAvatar);'"; ?>>
                        <?php if (!$userAvatar) echo $initials; ?>
                    </div>
                </div>
            </header>

            <?php if ($tab == 'overview'): ?>
                <div class="dashboard-grid">
                    <div class="stat-card" style="grid-column: span 2; justify-content: space-between; padding: 40px;">
                        <div style="display: flex; align-items: center; gap: 30px;">
                            <div id="lock-icon-container" style="width: 80px; height: 80px; border-radius: 20px; background: <?php echo ($currentStatus == 'Unlocked') ? 'rgba(1, 181, 116, 0.1)' : 'rgba(238, 93, 80, 0.1)'; ?>; display: flex; align-items: center; justify-content: center; font-size: 32px; color: <?php echo ($currentStatus == 'Unlocked') ? '#01B574' : '#EE5D50'; ?>; transition: all 0.3s ease;">
                                <i id="lock-icon" class="fas <?php echo ($currentStatus == 'Unlocked') ? 'fa-lock-open' : 'fa-lock'; ?>"></i>
                            </div>
                            <div>
                                <h3 style="color: var(--text-muted); margin-bottom: 5px;">Main Door Status</h3>
                                <p id="lock-status-text" style="font-size: 32px; font-weight: 700; color: <?php echo ($currentStatus == 'Unlocked') ? '#01B574' : '#EE5D50'; ?>;"><?php echo $currentStatus; ?></p>
                            </div>
                        </div>
                        <button id="lock-toggle-btn" class="btn-auth" style="width: auto; padding: 15px 40px; border-radius: 15px;">
                            <?php echo ($currentStatus == 'Unlocked') ? 'Lock Door' : 'Unlock Door'; ?>
                        </button>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-id-card"></i></div>
                        <div class="stat-info">
                            <h3>My RFID Card</h3>
                            <p style="font-size: 18px;"><?php echo $cardUid ?: 'Not Assigned'; ?></p>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon"><i class="fas fa-shield-alt"></i></div>
                        <div class="stat-info">
                            <h3>Security Level</h3>
                            <p style="font-size: 18px; color: #01B574;">High (OTP Active)</p>
                        </div>
                    </div>
                </div>

                <div style="margin-top: 40px;">
                    <div class="activity-section">
                        <h3 style="margin-bottom: 20px;">Weekly Entry Activity</h3>
                        <canvas id="userActivityChart" height="100"></canvas>
                    </div>
                </div>

                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        const ctx = document.getElementById('userActivityChart').getContext('2d');
                        new Chart(ctx, {
                            type: 'bar',
                            data: {
                                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                                datasets: [{
                                    label: 'Unlocks',
                                    data: [5, 8, 3, 12, 7, 4, 6],
                                    backgroundColor: '#4318FF',
                                    borderRadius: 8
                                }]
                            },
                            options: { 
                                responsive: true, 
                                plugins: { legend: { display: false } },
                                scales: { y: { beginAtZero: true, grid: { display: false } }, x: { grid: { display: false } } }
                            }
                        });
                    });
                </script>

            <?php elseif ($tab == 'history'): ?>
                <?php include 'history_module.php'; ?>
            <?php elseif ($tab == 'notifications'): ?>
                <div class="activity-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                        <h2 style="font-size: 20px; margin: 0;">System Notifications</h2>
                        <form method="POST" onsubmit="return confirm('Are you sure you want to clear your notification history?');">
                            <button type="submit" name="clear_notifications" class="btn-clear">Clear All</button>
                        </form>
                    </div>

                    <?php
                    $notifStmt = $pdo->prepare("SELECT * FROM lock_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
                    $notifStmt->execute([$userId]);
                    $notifs = $notifStmt->fetchAll(PDO::FETCH_ASSOC);

                    if (empty($notifs)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 20px;">No notifications for your account.</p>
                    <?php else: ?>
                        <?php foreach ($notifs as $n): ?>
                            <div style="padding: 15px; border-bottom: 1px solid rgba(0,0,0,0.05); display: flex; align-items: center; gap: 15px;">
                                <div style="width: 8px; height: 8px; border-radius: 50%; background: var(--primary-color);"></div>
                                <div>
                                    <p style="margin: 0; font-weight: 500;">Door <?php echo $n['action']; ?>ed via <?php echo strtoupper($n['device']); ?></p>
                                    <span style="font-size: 12px; color: var(--text-muted);"><?php echo date('M d, Y - h:i A', strtotime($n['created_at'])); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

            <?php elseif ($tab == 'settings'): ?>
                <?php include 'user_settings.php'; ?>
            <?php endif; ?>

        </main>
    </div>

    <nav class="mobile-nav">
        <a href="?tab=overview" class="mobile-nav-item <?php echo $tab == 'overview' ? 'active' : ''; ?>">
            <i class="fas fa-home"></i>
            <span>Home</span>
        </a>
        <a href="?tab=history" class="mobile-nav-item <?php echo $tab == 'history' ? 'active' : ''; ?>">
            <i class="fas fa-clock"></i>
            <span>History</span>
        </a>
        <a href="?tab=notifications" class="mobile-nav-item <?php echo $tab == 'notifications' ? 'active' : ''; ?>">
            <i class="fas fa-bell"></i>
            <span>Alerts</span>
        </a>
        <a href="?tab=settings" class="mobile-nav-item <?php echo $tab == 'settings' ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i>
            <span>Settings</span>
        </a>
        <a href="logout.php" class="mobile-nav-item logout-link">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    </nav>

    <script>
        let currentLockStatus = "<?= $currentStatus ?>";
        const btn = document.getElementById('lock-toggle-btn');

        if(btn) {
            btn.addEventListener('click', function () {
                const action = (currentLockStatus === 'Unlocked') ? 'lock' : 'unlock';
                btn.disabled = true;
                btn.innerText = "Connecting...";

                fetch('toggle_lock_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=' + action
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        currentLockStatus = (currentLockStatus === 'Unlocked') ? 'Locked' : 'Unlocked';
                        updateUI(currentLockStatus === 'Locked');
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(err => {
                    console.log("API error:", err);
                    currentLockStatus = (currentLockStatus === 'Unlocked') ? 'Locked' : 'Unlocked';
                    updateUI(currentLockStatus === 'Locked');
                })
                .finally(() => btn.disabled = false);
            });
        }

        function updateUI(isLocked) {
            const statusText = document.getElementById('lock-status-text');
            const icon = document.getElementById('lock-icon');
            const iconContainer = document.getElementById('lock-icon-container');

            if (isLocked) {
                statusText.innerText = 'Locked';
                statusText.style.color = '#EE5D50';
                icon.className = 'fas fa-lock';
                iconContainer.style.background = 'rgba(238, 93, 80, 0.1)';
                iconContainer.style.color = '#EE5D50';
                btn.innerText = 'Unlock Door';
            } else {
                statusText.innerText = 'Unlocked';
                statusText.style.color = '#01B574';
                icon.className = 'fas fa-lock-open';
                iconContainer.style.background = 'rgba(1, 181, 116, 0.1)';
                iconContainer.style.color = '#01B574';
                btn.innerText = 'Lock Door';
            }
        }
    </script>
</body>
</html>
