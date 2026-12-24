<!doctype html>
<html lang="ja">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>コトナニ | 今年何した？</title>
  <link rel="stylesheet" href="style.css">
</head>

<body>
  <header class="header">
    <div class="header-inner">
      <a class="brand" href="#" aria-label="コトナニトップ">
        <span class="brand-main">コトナニ</span>
        <span class="brand-sub">今年何した？</span>
      </a>
      <nav class="nav" aria-label="メインナビゲーション">
        <a class="active" href="#">ホーム</a>
        <a href="#calendar">カレンダー</a>
      </nav>
      <div class="header-actions">
        <button class="icon-button" type="button" aria-label="検索">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="11" cy="11" r="6.5" stroke="currentColor" stroke-width="1.8" />
            <path d="m16 16 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
          </svg>
        </button>
        <button class="login-button" type="button">ログイン</button>
      </div>
    </div>
  </header>

  <main class="main">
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
      <div class="section-heading">
        <h2>みんなが今年やったこと</h2>
      </div>
    </section>

  </main>

  <script>
    const weekdays = ["日", "月", "火", "水", "木", "金", "土"];
    const calendarDays = [];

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
      return `<button class="day" type="button"><span class="day-number">${label}</span><span class="day-week">${weekday}</span></button>`;
    }).join("");
  </script>
</body>

</html>