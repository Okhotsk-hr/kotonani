<?php
declare(strict_types=1);

session_start();

$userId = $_SESSION['user_id'] ?? null;
if (is_string($userId) && !isset($_SESSION['logout_csrf_token'])) {
  $_SESSION['logout_csrf_token'] = bin2hex(random_bytes(32));
}

$updateHistory = [];
$updateHistoryLoadError = false;
$updateHistoryFile = __DIR__ . '/update_history.csv';
$updateHistoryHandle = fopen($updateHistoryFile, 'rb');

if ($updateHistoryHandle === false) {
  error_log('Update history CSV error: unable to open ' . $updateHistoryFile);
  http_response_code(500);
  $updateHistoryLoadError = true;
} else {
  try {
    $header = fgetcsv($updateHistoryHandle, 0, ',', '"', '');
    if ($header !== ['date', 'description']) {
      throw new RuntimeException('Unexpected CSV header.');
    }

    while (($row = fgetcsv($updateHistoryHandle, 0, ',', '"', '')) !== false) {
      if ($row === [null]) {
        continue;
      }

      if (
        count($row) !== 2
        || !is_string($row[0])
        || !is_string($row[1])
        || trim($row[1]) === ''
      ) {
        throw new RuntimeException('Invalid CSV row.');
      }

      $date = DateTimeImmutable::createFromFormat('!Y-m-d', $row[0]);
      if ($date === false || $date->format('Y-m-d') !== $row[0]) {
        throw new RuntimeException('Invalid date in CSV row.');
      }

      $updateHistory[] = [
        'date' => $date,
        'description' => $row[1],
      ];
    }

    usort(
      $updateHistory,
      static fn (array $first, array $second): int => $second['date'] <=> $first['date']
    );
  } catch (RuntimeException $exception) {
    error_log('Update history CSV error: ' . $exception->getMessage());
    http_response_code(500);
    $updateHistory = [];
    $updateHistoryLoadError = true;
  } finally {
    fclose($updateHistoryHandle);
  }
}
?>
<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>コトナニとは | コトナニ</title>
  <link rel="stylesheet" href="style.css">
</head>

<body>
  <header class="header">
    <div class="header-inner">
      <a class="brand" href="index.php" aria-label="コトナニトップ">
        <span class="brand-main">コトナニ</span>
        <span class="brand-sub">今年何した？</span>
      </a>
      <nav class="nav" aria-label="メインナビゲーション">
        <a href="index.php">ホーム</a>
        <a href="index.php#calendar">カレンダー</a>
        <a class="active" href="aboutkotonani.php">コトナニとは</a>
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
    <section class="section">
      <div class="section-heading">
        <h1>コトナニとは</h1>
      </div>
      <article class="about-card">
        <p>コトナニは、2026年を振り返る「今年何した」と、2027年に向けた「今年何する」の投稿を通じて、みんなの出来事や目標を共有できます。</p>

        <h2>コトナニの目的</h2>
        <p>「今年何した」では、次のような出来事を自由に共有できます。</p>
        <ul>
          <li>頑張ったこと</li>
          <li>嬉しかったこと</li>
          <li>楽しかったこと</li>
          <li>挑戦したこと</li>
          <li>その他</li>
        </ul>
        <p>「今年何する」では、次のような出来事を自由に共有できます。</p>
        <ul>
          <li>挑戦してみたいこと</li>
          <li>今年達成したい目標</li>
          <li>続けたい習慣や取り組み</li>
          <li>行ってみたい場所や参加したいこと</li>
          <li>その他</li>
        </ul>
        <p>投稿者の名前やアカウントIDは表示されません。</p>

        <h2>投稿の注意事項</h2>
        <p>投稿には、次のような個人情報や、それを特定するためにつながる情報を書かないでください。</p>
        <ul>
          <li>本名、住所、電話番号、メールアドレス</li>
          <li>生年月日</li>
          <li>家族・友人・知人など、第三者の個人情報</li>
          <li>特定の場所や行動につながる詳細な情報</li>
        </ul>
        <p>投稿内容は公開されるため、書いた内容から本人や第三者が特定されないか確認してから投稿してください。</p>
        <p>運営が不適切または個人情報を含むと判断した投稿は、削除または非表示にする場合があります。</p>

        <h2>投稿を見る</h2>
        <ol>
          <li>トップページを開く</li>
          <li>「今年何した」「今年何する」を選ぶ</li>
          <li>その種類のカテゴリを「すべて」または好きなカテゴリに選ぶ</li>
          <li>表示された投稿カードを読む</li>
        </ol>
        <p>投稿はランダムな順番で表示されます。</p>

        <h2>アカウントを作成する</h2>
        <ol>
          <li>「ログイン/新規登録」を開く</li>
          <li>「アカウント作成」を選ぶ</li>
          <li>IDとパスワードを入力して登録する</li>
        </ol>
        <p>登録後は自動的にログインします。</p>

        <h2>投稿する</h2>
        <ol>
          <li>アカウントでログインする</li>
          <li>トップページの「投稿する」を押す</li>
          <li>「今年何した」「今年何する」の種類を選ぶ</li>
          <li>投稿内容を入力する</li>
          <li>選んだ種類のカテゴリを1つ以上選ぶ</li>
          <li>「投稿する」を押す</li>
        </ol>

        <h2>投稿を管理する</h2>
        <p>ログイン後、右上のアカウント名から「自分の投稿を管理」を開くと、自分の投稿を確認できます。</p>
        <ul>
          <li>投稿内容とカテゴリを編集できる</li>
          <li>投稿を削除できる</li>
        </ul>
        <p>他のユーザーの投稿は編集・削除できません。</p>

        <h2>更新履歴</h2>
        <?php if ($updateHistoryLoadError): ?>
          <p class="update-history-message" role="alert">更新履歴を読み込めませんでした。CSVファイルの内容を確認してください。</p>
        <?php elseif ($updateHistory === []): ?>
          <p class="update-history-message">更新履歴はまだありません。</p>
        <?php else: ?>
          <ul class="update-history-list">
            <?php foreach ($updateHistory as $entry): ?>
              <li>
                <time datetime="<?= htmlspecialchars($entry['date']->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($entry['date']->format('Y年n月j日'), ENT_QUOTES, 'UTF-8') ?>
                </time>
                <p><?= htmlspecialchars($entry['description'], ENT_QUOTES, 'UTF-8') ?></p>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </article>
    </section>
  </main>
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
