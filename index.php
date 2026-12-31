<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db/db.php';

$userId = $_SESSION['user_id'] ?? null;
if (is_string($userId) && !isset($_SESSION['logout_csrf_token'])) {
  $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$postFlash = $_SESSION['post_flash'] ?? null;
unset($_SESSION['post_flash']);

$requestedDebugSeconds = $_GET['newyear'] ?? null;
$debugSecondsBeforeNewYear = is_string($requestedDebugSeconds)
  ? filter_var($requestedDebugSeconds, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 0, 'max_range' => 3600],
  ])
  : false;

$postTypes = [
  'done' => '今年何した',
  'plan' => '今年何する',
];
$postCategories = [
  'done' => [
    '頑張ったこと',
    '嬉しかったこと',
    '楽しかったこと',
    '挑戦したこと',
    'その他',
  ],
  'plan' => [
    '挑戦してみたいこと',
    '今年達成したい目標',
    '続けたい習慣や取り組み',
    '行ってみたい場所や参加したいこと',
    'その他',
  ],
];
$postTables = [
  'done' => ['posts' => 'kotonani_post', 'categories' => 'kotonani_post_categories'],
  'plan' => ['posts' => 'kotonani_post27', 'categories' => 'kotonani_post27_categories'],
];
$requestedView = $_GET['view'] ?? 'done';
$selectedView = is_string($requestedView) && isset($postTypes[$requestedView])
  ? $requestedView
  : null;
$availableCategories = $selectedView !== null ? $postCategories[$selectedView] : [];
$requestedCategory = $_GET['category'] ?? 'all';
$selectedCategory = is_string($requestedCategory)
  && ($requestedCategory === 'all' || in_array($requestedCategory, $availableCategories, true))
    ? $requestedCategory
    : null;

$posts = [];
$postLoadError = $selectedView === null || $selectedCategory === null;
if ($postLoadError) {
  http_response_code(400);
}

if (!$postLoadError) {
  try {
    $tables = $postTables[$selectedView];
    $query = "SELECT posts.body,
        GROUP_CONCAT(categories.category ORDER BY categories.category SEPARATOR '|') AS categories
      FROM {$tables['posts']} AS posts
      LEFT JOIN {$tables['categories']} AS categories ON categories.post_id = posts.id
      WHERE posts.is_visible = 1 ";
    $parameters = [];
    if ($selectedCategory !== 'all') {
      $query .= 'AND EXISTS (
          SELECT 1
          FROM ' . $tables['categories'] . ' AS selected_categories
          WHERE selected_categories.post_id = posts.id
            AND selected_categories.category = :category
        ) ';
      $parameters['category'] = $selectedCategory;
    }
    $query .= 'GROUP BY posts.id, posts.body ORDER BY RAND() LIMIT 10';

    $statement = getDbConnection()->prepare($query);
    $statement->execute($parameters);
    $posts = $statement->fetchAll();
  } catch (PDOException $exception) {
    error_log('Post list database error: ' . $exception->getMessage());
    http_response_code(500);
    $postLoadError = true;
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>コトナニ | 今年何した？</title>
  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>

<body>
  <header class="header">
    <div class="header-inner">
      <a class="brand" href="index.php" aria-label="コトナニトップ">
        <span class="brand-main">コトナニ</span>
        <span class="brand-sub">今年何した？</span>
      </a>
      <nav class="nav" aria-label="メインナビゲーション">
        <a class="active" href="#">ホーム</a>
        <a href="#calendar">カレンダー</a>
        <a href="aboutkotonani.php">コトナニとは</a>
        <a href="https://forms.gle/rWcuK3W2ozQU4vP88" target="_blank" rel="noopener noreferrer">リクエスト</a>
      </nav>
      <div class="header-actions">
        <?php if (is_string($userId)): ?>
          <details class="account-menu">
            <summary class="login-button"><?= htmlspecialchars($userId, ENT_QUOTES, 'UTF-8') ?></summary>
            <div class="account-menu-panel">
              <form action="post/manage.php" method="get">
                <button type="submit">自分の投稿を管理</button>
              </form>
              <form action="login/logout.php" method="post">
                <input
                  type="hidden"
                  name="csrf_token"
                  value="<?= htmlspecialchars($_SESSION['logout_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">ログアウト</button>
              </form>
            </div>
          </details>
        <?php else: ?>
          <a class="login-button" href="login/login.php">ログイン/新規登録</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="main">
    <section class="countdown" aria-labelledby="countdown-title">
      <div class="countdown-heading">
        <p class="countdown-kicker">NEW YEAR 2027</p>
        <h1 id="countdown-title">2027年まで</h1>
      </div>
      <div class="countdown-timer" id="countdown-timer" role="timer" aria-live="polite">
        <div class="countdown-unit">
          <span class="countdown-value" id="countdown-hours">0</span>
          <span class="countdown-label">時間</span>
        </div>
        <div class="countdown-unit">
          <span class="countdown-value" id="countdown-minutes">0</span>
          <span class="countdown-label">分</span>
        </div>
        <div class="countdown-unit">
          <span class="countdown-value" id="countdown-seconds">0</span>
          <span class="countdown-label">秒</span>
        </div>
      </div>
    </section>

    <section class="section" id="calendar">
      <div class="section-heading">
        <div>
          <h2>カレンダー</h2>
        </div>
      </div>
      <div class="calendar-shell">
        <div class="calendar-grid" id="calendar-grid">
        </div>
      </div>
    </section>
    <section class="section">
      <nav class="post-type-tabs" aria-label="投稿の種類">
        <?php foreach ($postTypes as $type => $label): ?>
          <a
            href="index.php?view=<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>"
            <?= $selectedView === $type ? 'aria-current="page"' : '' ?>>
            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="section-heading">
        <h2><?= $selectedView === 'plan' ? 'みんなが今年すること' : 'みんなが今年やったこと' ?></h2>
        <?php if (is_string($userId)): ?>
          <form class="post-button-form" action="post/index.php" method="get">
            <input type="hidden" name="type" value="<?= htmlspecialchars($selectedView ?? 'done', ENT_QUOTES, 'UTF-8') ?>">
            <button class="post-button" type="submit">投稿する</button>
          </form>
        <?php endif; ?>
      </div>
      <form class="post-category-filter-form" action="index.php" method="get">
        <input type="hidden" name="view" value="<?= htmlspecialchars($selectedView ?? 'done', ENT_QUOTES, 'UTF-8') ?>">
        <label for="post-category-filter">カテゴリ</label>
        <select id="post-category-filter" name="category">
          <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>>すべて</option>
        <?php foreach ($availableCategories as $category): ?>
          <option
            value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"
            <?= $selectedCategory === $category ? 'selected' : '' ?>>
            <?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
        </select>
      </form>
      <?php if (is_string($postFlash)): ?>
        <p class="login-message" role="status"><?= htmlspecialchars($postFlash, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <?php if ($postLoadError): ?>
        <p class="login-message" role="alert">
          <?= $selectedView === null
            ? '指定された投稿の種類はありません。'
            : ($selectedCategory === null
              ? '指定されたカテゴリはありません。'
              : '投稿を読み込めませんでした。投稿テーブルの設定を確認してください。') ?>
        </p>
      <?php elseif ($posts === []): ?>
        <p class="login-message">
          <?= $selectedCategory === 'all'
            ? ($selectedView === 'plan' ? '「今年何する」の投稿はまだありません。' : '投稿はまだありません。')
            : 'このカテゴリの投稿はまだありません。' ?>
        </p>
      <?php else: ?>
        <div class="post-list">
          <?php foreach ($posts as $post): ?>
            <?php if (is_string($post['body'] ?? null)): ?>
              <article class="post-card">
                <p><?= nl2br(htmlspecialchars($post['body'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php if (is_string($post['categories'] ?? null) && $post['categories'] !== ''): ?>
                  <ul class="post-categories-list">
                    <?php foreach (explode('|', $post['categories']) as $category): ?>
                      <li><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </article>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

  </main>

  <div class="new-year-celebration" id="new-year-celebration" aria-hidden="true">
    <div class="new-year-message">
      <p>HAPPY NEW YEAR</p>
      <strong>2027</strong>
    </div>
  </div>

  <script>
    const debugSecondsBeforeNewYear = <?= $debugSecondsBeforeNewYear === false
      ? 'null'
      : (string) $debugSecondsBeforeNewYear ?>;
    const countdownTarget = debugSecondsBeforeNewYear === null
      ? new Date(2027, 0, 1, 0, 0, 0)
      : new Date(Date.now() + debugSecondsBeforeNewYear * 1000);
    let hasCelebrated = false;

    const celebrateNewYear = (showEffects) => {
      if (hasCelebrated) return;
      hasCelebrated = true;

      const countdown = document.querySelector(".countdown");
      const celebration = document.getElementById("new-year-celebration");
      countdown.classList.add("is-new-year");
      countdown.setAttribute("aria-label", "2027年になりました");
      document.getElementById("countdown-title").textContent = "2027年になりました";
      document.getElementById("countdown-timer").hidden = true;

      if (!showEffects) return;

      countdown.classList.add("is-celebrating");
      celebration.classList.add("is-active");
      celebration.setAttribute("aria-hidden", "false");

      const colors = ["#ff7657", "#ffc95c", "#5d75ce", "#ffffff"];
      for (let index = 0; index < 70; index++) {
        const piece = document.createElement("span");
        piece.className = "confetti-piece";
        piece.style.setProperty("--confetti-left", `${Math.random() * 100}%`);
        piece.style.setProperty("--confetti-delay", `${Math.random() * 1.2}s`);
        piece.style.setProperty("--confetti-duration", `${2.6 + Math.random() * 2.2}s`);
        piece.style.setProperty("--confetti-color", colors[index % colors.length]);
        piece.style.setProperty("--confetti-rotation", `${Math.random() * 720 - 360}deg`);
        celebration.appendChild(piece);
      }

      window.setTimeout(() => {
        celebration.classList.remove("is-active");
        celebration.setAttribute("aria-hidden", "true");
      }, Math.min(6500, countdownTarget.getTime() + 5 * 60 * 1000 - Date.now()));
    };

    const updateCountdown = () => {
      const now = Date.now();
      const remainingMilliseconds = Math.max(0, countdownTarget.getTime() - now);
      const remainingSeconds = Math.floor(remainingMilliseconds / 1000);
      const hours = Math.floor(remainingSeconds / 3600);
      const minutes = Math.floor((remainingSeconds % 3600) / 60);
      const seconds = remainingSeconds % 60;

      document.getElementById("countdown-hours").textContent = String(hours).padStart(2, "0");
      document.getElementById("countdown-minutes").textContent = String(minutes).padStart(2, "0");
      document.getElementById("countdown-seconds").textContent = String(seconds).padStart(2, "0");

      if (remainingMilliseconds === 0) {
        const celebrationEndsAt = countdownTarget.getTime() + 5 * 60 * 1000;
        celebrateNewYear(now < celebrationEndsAt);
      }
    };

    updateCountdown();
    window.setInterval(updateCountdown, 1000);

    document.getElementById("post-category-filter").addEventListener("change", (event) => {
      event.currentTarget.form.requestSubmit();
    });

    const weekdays = ["日", "月", "火", "水", "木", "金", "土"];
    const calendarDays = [];
    const today = new Date();

    for (let year = 2026, month = 11, day = 25; ; day++) {
      const date = new Date(year, month, day);
      if (date.getFullYear() === 2027 && date.getMonth() === 0 && date.getDate() > 6) break;
      calendarDays.push({
        date,
        label: `${date.getMonth() + 1}/${date.getDate()}`
      });
      if (date.getFullYear() === 2027 && date.getMonth() === 0 && date.getDate() === 6) break;
    }

    const grid = document.getElementById("calendar-grid");
    const leadingBlanks = Array(calendarDays[0].date.getDay()).fill(
      '<div class="day blank" aria-hidden="true"></div>'
    ).join("");
    grid.innerHTML = weekdays.map((weekday) =>
      `<div class="calendar-weekday">${weekday}</div>`
    ).join("") + leadingBlanks + calendarDays.map(({ date, label }) => {
      const weekday = weekdays[date.getDay()];
    const isToday = date.getFullYear() === today.getFullYear()
      && date.getMonth() === today.getMonth()
      && date.getDate() === today.getDate();
    return `<button class="day${isToday ? " today" : ""}" type="button"${isToday ? ' aria-current="date"' : ""}><span class="day-number">${label}</span><span class="day-week">${weekday}</span></button>`;
    }).join("");
  </script>
  <dialog class="logout-confirm-dialog" id="logout-confirm-dialog" aria-labelledby="logout-confirm-title">
    <p class="logout-confirm-message" id="logout-confirm-title">ログアウトしますか？</p>
    <div class="logout-confirm-actions">
      <button type="button" data-logout-cancel>戻る</button>
      <button class="logout-confirm-submit" type="button" data-logout-confirm>ログアウト</button>
    </div>
  </dialog>
  <script>
    const logoutDialog = document.getElementById("logout-confirm-dialog");
    let logoutFormToSubmit = null;

    document.querySelectorAll('form[action="login/logout.php"]').forEach((form) => {
      form.addEventListener("submit", (event) => {
        event.preventDefault();
        logoutFormToSubmit = form;
        logoutDialog.showModal();
      });
    });

    document.querySelector("[data-logout-cancel]").addEventListener("click", () => {
      logoutDialog.close();
    });
    logoutDialog.addEventListener("close", () => {
      logoutFormToSubmit = null;
    });
    document.querySelector("[data-logout-confirm]").addEventListener("click", () => {
      if (logoutFormToSubmit === null) return;
      const form = logoutFormToSubmit;
      logoutFormToSubmit = null;
      logoutDialog.close();
      form.submit();
    });
  </script>
</body>

</html>