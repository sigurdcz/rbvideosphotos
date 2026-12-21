<?php
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageTitle = 'Analytika';
$activeView = in_array(($activeView ?? 'overview'), ['overview', 'health', 'visits', 'events'], true) ? $activeView : 'overview';
$viewUrl = static fn(string $view) => '/admin/analytics?' . http_build_query(['view' => $view, 'days' => $days]);
$deviceLabels = ['desktop' => 'Počítač', 'mobile' => 'Mobil', 'tablet' => 'Tablet', 'unknown' => 'Neznámé'];
$measurementDisabled = $activeView === 'visits'
    ? empty($visitEnabled)
    : ($activeView === 'events' ? empty($eventEnabled) : ($activeView === 'overview' && (empty($visitEnabled) || empty($eventEnabled))));
$renderTop = static function (string $title, array $rows, ?array $labels = null) use ($h): void {
    $max = 0;
    foreach ($rows as $row) { $max = max($max, (int) $row['visits']); }
    echo '<div class="card" style="padding:16px"><div class="card-title">' . $h($title) . '</div>';
    if ($rows === []) {
        echo '<p class="help-text">Za zvolené období bez dat.</p></div>';
        return;
    }
    echo '<table class="data-table" style="width:100%"><tbody>';
    foreach ($rows as $row) {
        $label = $labels[$row['label']] ?? $row['label'];
        $width = $max > 0 ? round((int) $row['visits'] / $max * 100) : 0;
        echo '<tr><td style="overflow-wrap:anywhere">' . $h($label)
            . '<div style="height:4px;background:#4f7cff;border-radius:2px;margin-top:4px;width:' . $h($width) . '%"></div></td>'
            . '<td style="text-align:right;white-space:nowrap">' . $h(number_format((int) $row['visits'], 0, ',', ' ')) . '</td></tr>';
    }
    echo '</tbody></table></div>';
};
ob_start(); ?>
<div class="page-header"><h1>Analytika</h1></div>
<p>Jedno místo pro dostupnost webu, vlastní měření návštěvnosti a frontendové události. Health monitoring neukládá údaje návštěvníků a neběží přes analytický beacon.</p>
<nav class="tabs analytics-tabs" aria-label="Sekce analytiky">
  <?php foreach (['overview' => 'Přehled', 'health' => 'Health', 'visits' => 'Návštěvnost', 'events' => 'Události'] as $viewKey => $viewLabel): ?>
    <a class="tab-btn <?= $activeView === $viewKey ? 'active' : '' ?>" href="<?= $h($viewUrl($viewKey)) ?>" <?= $activeView === $viewKey ? 'aria-current="page"' : '' ?>><?= $h($viewLabel) ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($measurementDisabled && $hasSite): ?><div class="alert alert-warning">Podrobné měření lze zapnout v <a href="/admin/settings">Nastavení</a> na kartě Cookies, consent a analytics.</div><?php endif; ?>
<?php if (!empty($loadError) && in_array($activeView, ['overview', 'visits'], true)): ?><div class="alert alert-danger"><?= $h($loadError) ?></div><?php endif; ?>
<?php if (!empty($anonymousLoadError)): ?><div class="alert alert-danger"><?= $h($anonymousLoadError) ?></div><?php endif; ?>
<?php if (!empty($healthLoadError) && in_array($activeView, ['overview', 'health'], true)): ?><div class="alert alert-danger"><?= $h($healthLoadError) ?></div><?php endif; ?>
<?php if (!empty($eventLoadError) && in_array($activeView, ['overview', 'events'], true)): ?><div class="alert alert-danger"><?= $h($eventLoadError) ?></div><?php endif; ?>
<?php if (!$hasSite): ?><div class="card"><p>Nejprve <a href="/admin/settings">nastavte web</a>.</p></div><?php endif; ?>

<form method="get" action="/admin/analytics" style="display:flex;gap:12px;flex-wrap:wrap;margin:20px 0;align-items:center">
  <input type="hidden" name="view" value="<?= $h($activeView) ?>">
  <label>Období
    <select name="days">
      <?php foreach ([7 => 'Posledních 7 dní', 30 => 'Posledních 30 dní', 90 => 'Posledních 90 dní', 365 => 'Posledních 365 dní'] as $value => $label): ?>
        <option value="<?= $h($value) ?>" <?= $days === $value ? 'selected' : '' ?>><?= $h($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit" class="btn btn-primary">Zobrazit</button>
</form>

<?php if (is_array($anonymousSummary ?? null)): ?>
<section class="analytics-section" aria-labelledby="anonymous-counts-heading">
  <div class="analytics-section__head">
    <div><h2 id="anonymous-counts-heading">Souhrnné počty</h2><p class="help-text">Zobrazení zahrnují opakovaná načtení i roboty. Odmítnutí počítá kliknutí na tlačítko „Odmítnout vše“.</p></div>
  </div>
  <div class="stats-grid">
    <div class="stat-card"><div class="stat-num"><?= $h(number_format($anonymousSummary['page_views'], 0, ',', ' ')) ?></div><div class="stat-lbl">Zobrazení stránek</div></div>
    <div class="stat-card"><div class="stat-num"><?= $h(number_format($anonymousSummary['reject_all'], 0, ',', ' ')) ?></div><div class="stat-lbl">Kliknutí na „Odmítnout vše“</div></div>
  </div>
  <?php if ($activeView === 'visits' && $anonymousSummary['daily'] !== []): ?>
    <div class="analytics-event-grid analytics-event-grid--wide">
      <div class="card" style="padding:16px">
        <div class="card-title">Denní součty</div>
        <table class="data-table" style="width:100%">
          <thead><tr><th>Datum</th><th>Zobrazení</th><th>Odmítnutí</th></tr></thead>
          <tbody>
          <?php foreach ($anonymousSummary['daily'] as $row): ?>
            <tr><td><?= $h($row['day']) ?></td><td><?= $h(number_format((int) $row['page_views'], 0, ',', ' ')) ?></td><td><?= $h(number_format((int) $row['reject_all'], 0, ',', ' ')) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php $renderTop('Nejčastěji zobrazené stránky', $anonymousSummary['top_paths']); ?>
    </div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($activeView === 'overview'): ?>
<section class="analytics-section" aria-labelledby="overview-heading">
  <div class="analytics-section__head">
    <div><h2 id="overview-heading">Přehled</h2><p class="help-text">Souhrn zdraví webu a návštěvnosti za zvolené období.</p></div>
  </div>
  <?php if (is_array($healthSummary)): ?>
    <?php
      $overviewLatest = $healthSummary['latest'];
      $overviewHealthy = !$healthSummary['stale'] && is_array($overviewLatest) && ($overviewLatest['status'] ?? '') === 'healthy';
      $overviewStateLabel = $healthSummary['stale'] ? 'Monitoring neběží' : ($overviewHealthy ? 'Web je zdravý' : 'Web má problém');
    ?>
    <div class="health-state <?= $overviewHealthy ? 'health-state--healthy' : 'health-state--unhealthy' ?>">
      <span class="health-state__dot" aria-hidden="true"></span>
      <div><strong><?= $h($overviewStateLabel) ?></strong><div><?= $overviewLatest ? 'Poslední kontrola: ' . $h($overviewLatest['checked_at']) . ' UTC' : 'Zatím neproběhla žádná kontrola.' ?></div></div>
      <a class="btn btn-secondary analytics-state-link" href="<?= $h($viewUrl('health')) ?>">Detail health</a>
    </div>
  <?php endif; ?>
  <div class="stats-grid analytics-overview-grid">
    <?php if (is_array($healthSummary)): ?>
      <div class="stat-card"><div class="stat-num"><?= $healthSummary['uptime'] === null ? '-' : $h(number_format((float) $healthSummary['uptime'], 2, ',', ' ')) . ' %' ?></div><div class="stat-lbl">Dostupnost</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format((int) $healthSummary['average_ms'], 0, ',', ' ')) ?> ms</div><div class="stat-lbl">Průměrná odezva</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format((int) $healthSummary['unhealthy'], 0, ',', ' ')) ?></div><div class="stat-lbl">Nezdravé kontroly</div></div>
    <?php endif; ?>
    <?php if (is_array($summary)): ?>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['visits'], 0, ',', ' ')) ?></div><div class="stat-lbl">Podrobně měřené návštěvy</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['uniques'], 0, ',', ' ')) ?></div><div class="stat-lbl">Unikátní návštěvníci</div></div>
    <?php endif; ?>
    <?php if (is_array($eventSummary)): ?>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($eventSummary['events'], 0, ',', ' ')) ?></div><div class="stat-lbl">Frontendové události</div></div>
    <?php endif; ?>
  </div>
  <div class="analytics-overview-actions">
    <a class="btn btn-secondary" href="<?= $h($viewUrl('health')) ?>">Podrobný health</a>
    <a class="btn btn-secondary" href="<?= $h($viewUrl('visits')) ?>">Podrobná návštěvnost</a>
    <a class="btn btn-secondary" href="<?= $h($viewUrl('events')) ?>">Podrobné události</a>
  </div>
</section>
<?php endif; ?>

<?php if ($activeView === 'events'): ?>
<section class="analytics-section" aria-labelledby="events-heading">
  <div class="analytics-section__head">
    <div><h2 id="events-heading">GTM události</h2><p class="help-text">Podrobný dashboard nad lokální evidencí frontendových událostí.</p></div>
    <a class="btn btn-secondary" href="/admin/gtm/events">Správa GTM událostí</a>
  </div>
  <div class="alert alert-info">Grafy ukazují události, které web předal do <code>dataLayer</code> nebo <code>gtag</code>. Potvrzují odeslání z webu, nikoli přijetí nebo zpracování v GA4 či Google Tag Manageru.</div>
  <?php if (is_array($eventSummary)): ?>
    <?php
      $eventCount = (int) $eventSummary['events'];
      $uniqueCount = (int) $eventSummary['daily_uniques'];
      $consentShare = $eventCount > 0 ? ((int) $eventSummary['consented_events'] / $eventCount * 100) : 0.0;
      $eventsPerUnique = $uniqueCount > 0 ? ($eventCount / $uniqueCount) : 0.0;
      $activeDays = count(array_filter($eventSummary['daily'], static fn(array $row): bool => (int) $row['events'] > 0));
      $dailyAverage = $activeDays > 0 ? ($eventCount / $activeDays) : 0.0;
      $trendWidth = 720;
      $trendHeight = 220;
      $trendPadX = 34;
      $trendPadY = 24;
      $trendPlotWidth = $trendWidth - ($trendPadX * 2);
      $trendPlotHeight = $trendHeight - ($trendPadY * 2);
      $trendRows = $eventSummary['daily'];
      $trendMax = 1;
      foreach ($trendRows as $row) { $trendMax = max($trendMax, (int) $row['events'], (int) $row['daily_uniques']); }
      $eventPoints = [];
      $uniquePoints = [];
      $trendDenominator = max(1, count($trendRows) - 1);
      foreach ($trendRows as $index => $row) {
          $x = $trendPadX + ($index / $trendDenominator * $trendPlotWidth);
          $eventY = $trendPadY + $trendPlotHeight - ((int) $row['events'] / $trendMax * $trendPlotHeight);
          $uniqueY = $trendPadY + $trendPlotHeight - ((int) $row['daily_uniques'] / $trendMax * $trendPlotHeight);
          $eventPoints[] = round($x, 1) . ',' . round($eventY, 1);
          $uniquePoints[] = round($x, 1) . ',' . round($uniqueY, 1);
      }
      $maxByEvent = 0;
      foreach ($eventSummary['by_event'] as $row) { $maxByEvent = max($maxByEvent, (int) $row['events']); }
      $maxByHour = max(1, ...array_map('intval', $eventSummary['by_hour']));
    ?>
    <p class="help-text">Období <?= $h($eventSummary['from']) ?> až <?= $h($eventSummary['to']) ?>.</p>
    <div class="stats-grid analytics-event-kpis">
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($eventSummary['events'], 0, ',', ' ')) ?></div><div class="stat-lbl">Události celkem</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($eventSummary['daily_uniques'], 0, ',', ' ')) ?></div><div class="stat-lbl">Denní anonymní návštěvníci</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($eventsPerUnique, 2, ',', ' ')) ?></div><div class="stat-lbl">Události na denního návštěvníka</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($dailyAverage, 1, ',', ' ')) ?></div><div class="stat-lbl">Průměr na aktivní den</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($consentShare, 1, ',', ' ')) ?> %</div><div class="stat-lbl">Události s výslovným souhlasem</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format($activeDays, 0, ',', ' ')) ?></div><div class="stat-lbl">Dny s aktivitou</div></div>
    </div>

    <div class="analytics-event-grid analytics-event-grid--wide">
      <div class="card analytics-chart-card analytics-chart-card--trend">
        <div class="analytics-chart-head"><div><div class="card-title">Vývoj událostí</div><p class="help-text">Denní odeslané události a denní anonymní návštěvníci.</p></div><div class="analytics-chart-legend"><span><i class="legend-dot legend-dot--events"></i>Události</span><span><i class="legend-dot legend-dot--uniques"></i>Návštěvníci</span></div></div>
        <?php if ($eventCount > 0): ?>
          <svg class="analytics-line-chart" viewBox="0 0 <?= $h($trendWidth) ?> <?= $h($trendHeight) ?>" role="img" aria-labelledby="event-trend-title event-trend-desc">
            <title id="event-trend-title">Vývoj frontendových událostí</title>
            <desc id="event-trend-desc">Čára událostí a denních anonymních návštěvníků od <?= $h($eventSummary['from']) ?> do <?= $h($eventSummary['to']) ?>.</desc>
            <?php for ($grid = 0; $grid <= 4; $grid++): $gridY = $trendPadY + ($grid / 4 * $trendPlotHeight); ?>
              <line class="analytics-line-chart__grid" x1="<?= $h($trendPadX) ?>" y1="<?= $h($gridY) ?>" x2="<?= $h($trendWidth - $trendPadX) ?>" y2="<?= $h($gridY) ?>" />
            <?php endfor; ?>
            <polyline class="analytics-line-chart__series analytics-line-chart__series--events" points="<?= $h(implode(' ', $eventPoints)) ?>" />
            <polyline class="analytics-line-chart__series analytics-line-chart__series--uniques" points="<?= $h(implode(' ', $uniquePoints)) ?>" />
            <text class="analytics-line-chart__label" x="<?= $h($trendPadX) ?>" y="<?= $h($trendHeight - 4) ?>"><?= $h($eventSummary['from']) ?></text>
            <text class="analytics-line-chart__label" text-anchor="end" x="<?= $h($trendWidth - $trendPadX) ?>" y="<?= $h($trendHeight - 4) ?>"><?= $h($eventSummary['to']) ?></text>
            <text class="analytics-line-chart__label" x="4" y="<?= $h($trendPadY + 4) ?>"><?= $h($trendMax) ?></text>
            <text class="analytics-line-chart__label" x="16" y="<?= $h($trendHeight - $trendPadY) ?>">0</text>
          </svg>
        <?php else: ?><p class="help-text">Za zvolené období bez dat.</p><?php endif; ?>
      </div>

      <div class="card analytics-chart-card">
        <div class="card-title">Rozdělení událostí</div>
        <p class="help-text">Podíl jednotlivých názvů eventů na celkovém objemu.</p>
        <div class="analytics-bar-list">
          <?php foreach ($eventSummary['by_event'] as $row): $share = $eventCount > 0 ? ((int) $row['events'] / $eventCount * 100) : 0; ?>
            <div class="analytics-bar-row">
              <div class="analytics-bar-row__label"><span><?= $h($row['label']) ?></span><strong><?= $h(number_format($row['events'], 0, ',', ' ')) ?> <small><?= $h(number_format($share, 1, ',', ' ')) ?> %</small></strong></div>
              <div class="analytics-bar-row__track"><span style="width:<?= $h($maxByEvent > 0 ? round((int) $row['events'] / $maxByEvent * 100, 2) : 0) ?>%"></span></div>
            </div>
          <?php endforeach; ?>
          <?php if ($eventSummary['by_event'] === []): ?><p class="help-text">Za zvolené období bez dat.</p><?php endif; ?>
        </div>
      </div>
    </div>

    <div class="analytics-event-grid">
      <div class="card analytics-chart-card">
        <div class="card-title">Aktivita během dne</div>
        <p class="help-text">Čas je uložený v serverové časové zóně. Vyšší sloupec znamená více událostí.</p>
        <div class="analytics-hour-chart" role="img" aria-label="Počet frontendových událostí podle hodiny dne">
          <?php foreach ($eventSummary['by_hour'] as $hour => $count): ?>
            <div class="analytics-hour-chart__item" title="<?= $h(sprintf('%02d:00 - %s událostí', $hour, number_format($count, 0, ',', ' '))) ?>">
              <span class="analytics-hour-chart__value"><?= $count > 0 ? $h($count) : '' ?></span>
              <div class="analytics-hour-chart__track"><span style="height:<?= $h(round((int) $count / $maxByHour * 100, 2)) ?>%"></span></div>
              <?php if ($hour % 3 === 0): ?><small><?= $h(sprintf('%02d', $hour)) ?></small><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card analytics-chart-card">
        <div class="card-title">Nejaktivnější stránky</div>
        <?php if ($eventSummary['by_path'] === []): ?><p class="help-text">Za zvolené období bez dat.</p><?php else: ?>
          <div class="table-scroll"><table class="data-table analytics-compact-table">
            <thead><tr><th>Stránka</th><th class="num">Události</th><th class="num">Denní návštěvníci</th></tr></thead>
            <tbody><?php foreach ($eventSummary['by_path'] as $row): ?><tr><td><code><?= $h($row['path']) ?></code></td><td class="num"><?= $h(number_format($row['events'], 0, ',', ' ')) ?></td><td class="num"><?= $h(number_format($row['daily_uniques'], 0, ',', ' ')) ?></td></tr><?php endforeach; ?></tbody>
          </table></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card analytics-chart-card analytics-event-detail-table">
      <div class="card-title">Detail událostí a stránek</div>
      <p class="help-text">Tabulková alternativa ke grafům a nejčastější kombinace stránky s událostí.</p>
      <?php if ($eventSummary['top_paths'] === []): ?><p class="help-text">Za zvolené období bez dat.</p><?php else: ?>
        <div class="table-scroll"><table class="data-table">
          <thead><tr><th>Stránka</th><th>Událost</th><th>Technický název</th><th class="num">Počet</th></tr></thead>
          <tbody><?php foreach ($eventSummary['top_paths'] as $row): ?><tr>
            <td><code><?= $h($row['path']) ?></code></td><td><?= $h($row['label']) ?></td><td><code><?= $h($row['event_name']) ?></code></td><td class="num"><?= $h(number_format($row['events'], 0, ',', ' ')) ?></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="card"><p>Historie frontendových událostí zatím není dostupná.</p></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($activeView === 'health'): ?>
<section class="analytics-section" aria-labelledby="health-heading">
  <div class="analytics-section__head">
    <div><h2 id="health-heading">Zdraví webu</h2><p class="help-text">Kontrola <code>/api/health</code> každých 10 minut. Bez záznamu déle než 20 minut je monitoring označen jako zastaralý.</p></div>
    <a class="btn btn-secondary" href="/api/health" target="_blank" rel="noopener">Otevřít health API</a>
  </div>
  <?php if (is_array($healthSummary)): ?>
    <?php
      $latest = $healthSummary['latest'];
      $currentHealthy = !$healthSummary['stale'] && is_array($latest) && ($latest['status'] ?? '') === 'healthy';
      $stateClass = $currentHealthy ? 'health-state--healthy' : 'health-state--unhealthy';
      $stateLabel = $healthSummary['stale'] ? 'Monitoring neběží' : ($currentHealthy ? 'Web je zdravý' : 'Web má problém');
    ?>
    <div class="health-state <?= $h($stateClass) ?>">
      <span class="health-state__dot" aria-hidden="true"></span>
      <div><strong><?= $h($stateLabel) ?></strong><div><?= $latest ? 'Poslední kontrola: ' . $h($latest['checked_at']) . ' UTC' : 'Zatím neproběhla žádná kontrola.' ?></div></div>
    </div>
    <div class="stats-grid">
      <div class="stat-card"><div class="stat-num"><?= $healthSummary['uptime'] === null ? '-' : $h(number_format((float) $healthSummary['uptime'], 2, ',', ' ')) . ' %' ?></div><div class="stat-lbl">Dostupnost z provedených kontrol</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format((int) $healthSummary['checks'], 0, ',', ' ')) ?></div><div class="stat-lbl">Provedené kontroly</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format((int) $healthSummary['unhealthy'], 0, ',', ' ')) ?></div><div class="stat-lbl">Nezdravé kontroly</div></div>
      <div class="stat-card"><div class="stat-num"><?= $h(number_format((int) $healthSummary['average_ms'], 0, ',', ' ')) ?> ms</div><div class="stat-lbl">Průměrná odezva</div></div>
    </div>
    <div class="card analytics-health-chart">
      <div class="card-title">Denní zdraví</div>
      <div class="health-chart" role="img" aria-label="Denní dostupnost webu">
        <?php foreach ($healthSummary['daily'] as $row): ?>
          <?php
            $uptime = $row['uptime'];
            $height = $uptime === null ? 4 : max(4, (int) round((float) $uptime));
            $barClass = $uptime === null ? 'health-chart__bar--empty' : ((int) $row['unhealthy'] > 0 ? 'health-chart__bar--warning' : 'health-chart__bar--healthy');
            $title = $row['day'] . ': ' . ($uptime === null ? 'bez dat' : number_format((float) $uptime, 2, ',', ' ') . ' %, kontrol ' . $row['checks']);
          ?>
          <div class="health-chart__day" title="<?= $h($title) ?>">
            <div class="health-chart__track"><span class="health-chart__bar <?= $h($barClass) ?>" style="height:<?= $h($height) ?>%"></span></div>
            <?php if (count($healthSummary['daily']) <= 31): ?><span><?= $h(substr($row['day'], 5)) ?></span><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="help-text">Šedý sloupec znamená, že pro daný den nejsou data. Nezapočítává se automaticky jako dostupnost; zastavený cron proto zůstane viditelný.</p>
    </div>
    <div class="card analytics-health-failures">
      <div class="card-title">Odhad délky výpadků</div>
      <?php if ($healthSummary['outages'] === []): ?>
        <p class="help-text"><?= $healthSummary['checks'] > 0
            ? 'Ve zvoleném období kontroly nezaznamenaly výpadek.'
            : 'Ve zvoleném období nejsou výsledky kontrol.' ?></p>
      <?php else: ?>
        <?php
          $formatMinutes = static function (int $minutes): string {
              return $minutes < 60 ? $minutes . ' min' : intdiv($minutes, 60) . ' h ' . ($minutes % 60) . ' min';
          };
          $outageStates = [
              'recovered' => 'Obnova potvrzena',
              'ongoing' => 'Bez potvrzené obnovy',
              'unknown' => 'Chybí další kontroly',
          ];
        ?>
        <div class="table-scroll"><table class="data-table" style="width:100%">
          <thead><tr><th>První chyba (UTC)</th><th>Poslední chyba (UTC)</th><th>První úspěch po výpadku (UTC)</th><th>Odhad délky</th><th>Stav</th></tr></thead>
          <tbody><?php foreach ($healthSummary['outages'] as $outage): ?>
            <?php
              $min = intdiv($outage['min_seconds'], 60);
              $max = $outage['max_seconds'] === null ? null : (int) ceil($outage['max_seconds'] / 60);
              if ($max !== null) {
                  $durationLabel = $min > 0 ? $formatMinutes($min) . ' až ' . $formatMinutes($max) : 'Do ' . $formatMinutes($max);
              } else {
                  $durationLabel = $min > 0 ? 'Nejméně ' . $formatMinutes($min) : 'Zatím nelze odhadnout';
              }
            ?>
            <tr>
              <td><?= $h(gmdate('Y-m-d H:i:s', $outage['first_failure'])) ?></td>
              <td><?= $h(gmdate('Y-m-d H:i:s', $outage['last_failure'])) ?></td>
              <td><?= $outage['recovered_at'] === null ? '—' : $h(gmdate('Y-m-d H:i:s', $outage['recovered_at'])) ?></td>
              <td><?= $h($durationLabel) ?></td>
              <td><?= $h($outageStates[$outage['state']]) ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <p class="help-text">Odhad předpokládá souvislý výpadek mezi neúspěšnými kontrolami. Ukazujeme až 20 posledních výpadků ve zvoleném období. Mezery v monitoringu delší než 20 minut se do délky nepočítají.</p>
      <?php endif; ?>
    </div>
    <div class="card analytics-health-failures">
      <div class="card-title">Poslední zaznamenané problémy</div>
      <?php if ($healthSummary['recent_failures'] === []): ?>
        <p class="help-text">Ve zvoleném období není uložený žádný nezdravý výsledek.</p>
      <?php else: ?>
        <div style="overflow-x:auto"><table class="data-table" style="width:100%">
          <thead><tr><th>Čas UTC</th><th>HTTP</th><th>Databáze</th><th>Kód</th><th>Odezva</th><th>Zdroj</th></tr></thead>
          <tbody><?php foreach ($healthSummary['recent_failures'] as $failure): ?><tr>
            <td><?= $h($failure['checked_at']) ?></td>
            <td><?= $failure['http_status'] === null ? '-' : $h($failure['http_status']) ?></td>
            <td><?= $h($failure['database_status']) ?></td>
            <td><code><?= $h($failure['error_code'] ?? 'unknown') ?></code></td>
            <td><?= $h($failure['response_time_ms']) ?> ms</td>
            <td><?= $h($failure['source']) ?></td>
          </tr><?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="card"><p>Historie zdraví zatím není dostupná.</p></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($activeView === 'visits'): ?>
<section class="analytics-section" aria-labelledby="visits-heading">
<h2 id="visits-heading">Podrobné měření návštěvnosti</h2>
<p>Nové podrobné záznamy vznikají po analytickém souhlasu a používají cookie <code>cms_vid</code>. Přehled může obsahovat i starší záznamy z doby před zavedením této podmínky. Podrobné záznamy se uchovávají 14 měsíců.</p>

<?php if (is_array($summary)): ?>
<p class="help-text">Období <?= $h($summary['from']) ?> až <?= $h($summary['to']) ?>.</p>
<div class="stats-grid">
  <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['visits'], 0, ',', ' ')) ?></div><div class="stat-lbl">Návštěvy (zobrazení stránek)</div></div>
  <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['uniques'], 0, ',', ' ')) ?></div><div class="stat-lbl">Unikátní návštěvníci (součet denních)</div></div>
  <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['consented_uniques'], 0, ',', ' ')) ?></div><div class="stat-lbl">Unikátní se souhlasem (cookie)</div></div>
  <div class="stat-card"><div class="stat-num"><?= $h(number_format((float) $summary['consent_share'], 1, ',', ' ')) ?> %</div><div class="stat-lbl">Podíl návštěv se souhlasem</div></div>
  <div class="stat-card"><div class="stat-num"><?= $h(number_format($summary['bots'], 0, ',', ' ')) ?></div><div class="stat-lbl">Roboti (nezapočteni)</div></div>
</div>
<p class="help-text">Denní unikátní návštěvníci vycházejí z otisku, který se mění každý den. Unikátní návštěvníci podle cookie se za zvolené období sčítají podle počtu různých identifikátorů.</p>

<?php $maxDay = 0; foreach ($summary['daily'] as $row) { $maxDay = max($maxDay, (int) $row['visits']); } ?>
<div class="card" style="padding:16px">
  <div class="card-title">Denní návštěvy</div>
  <div style="overflow-x:auto">
    <table class="data-table" style="width:100%">
      <thead><tr><th>Den</th><th style="width:60%"></th><th style="text-align:right">Návštěvy</th><th style="text-align:right">Unikátní</th></tr></thead>
      <tbody>
      <?php foreach (array_reverse($summary['daily']) as $row): ?>
        <tr>
          <td style="white-space:nowrap"><?= $h($row['day']) ?></td>
          <td><div style="height:8px;background:#4f7cff;border-radius:2px;width:<?= $h($maxDay > 0 ? round($row['visits'] / $maxDay * 100) : 0) ?>%"></div></td>
          <td style="text-align:right"><?= $h($row['visits']) ?></td>
          <td style="text-align:right"><?= $h($row['uniques']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;margin-top:16px">
  <?php $renderTop('Nejnavštěvovanější stránky', $summary['top_paths']); ?>
  <?php $renderTop('Odkud přišli (referrer)', $summary['top_referrers']); ?>
  <?php $renderTop('Zdroje kampaní (utm_source)', $summary['top_sources']); ?>
  <?php $renderTop('Zařízení', $summary['devices'], $deviceLabels); ?>
</div>
<?php endif; ?>
</section>
<?php endif; ?>
<?php $slot = ob_get_clean(); require __DIR__ . '/../layouts/main.php'; ?>
