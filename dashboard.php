<?php
require __DIR__ . '/config_mysqli.php';
session_start();

// ตรวจสอบการล็อกอินก่อนเข้า
if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

// ฟังก์ชันดึงข้อมูล
function fetch_all($mysqli, $sql) {
  $res = $mysqli->query($sql);
  if (!$res) return [];
  $rows = [];
  while ($row = $res->fetch_assoc()) $rows[] = $row;
  $res->free();
  return $rows;
}

// ดึงข้อมูลจาก Views
$monthly = fetch_all($mysqli, "SELECT ym, net_sales FROM v_monthly_sales");
$category = fetch_all($mysqli, "SELECT category, net_sales FROM v_sales_by_category");
$region = fetch_all($mysqli, "SELECT region, net_sales FROM v_sales_by_region");
$topProducts = fetch_all($mysqli, "SELECT product_name, qty_sold, net_sales FROM v_top_products");
$payment = fetch_all($mysqli, "SELECT payment_method, net_sales FROM v_payment_share");
$hourly = fetch_all($mysqli, "SELECT hour_of_day, net_sales FROM v_hourly_sales");
$newReturning = fetch_all($mysqli, "SELECT date_key, new_customer_sales, returning_sales FROM v_new_vs_returning ORDER BY date_key");

// KPI 30 วันล่าสุด
$kpiRes = fetch_all($mysqli, "
  SELECT
    (SELECT SUM(net_amount) FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS sales_30d,
    (SELECT SUM(quantity) FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS qty_30d,
    (SELECT COUNT(DISTINCT customer_id) FROM fact_sales WHERE date_key >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)) AS buyers_30d
");
$kpi = $kpiRes ? $kpiRes[0] : ['sales_30d'=>0, 'qty_30d'=>0, 'buyers_30d'=>0];

function nf($n) { return number_format((float)$n, 2); }
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard | Retail DW</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<style>
body {
  background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
  color: #222;
  font-family: 'Kanit', sans-serif;
}
.navbar {
  background: linear-gradient(90deg, #f97316, #ef4444, #e11d48);
}
.navbar-brand {
  font-weight: 600;
  color: #fff !important;
}
.card {
  background: #fff;
  border-radius: 1rem;
  border: none;
  box-shadow: 0 4px 20px rgba(0,0,0,0.15);
  transition: all .2s ease;
}
.card:hover {
  transform: translateY(-4px);
  box-shadow: 0 8px 24px rgba(0,0,0,0.2);
}
.card h5 {
  color: #111;
}
.kpi {
  font-size: 1.7rem;
  font-weight: 700;
  background: linear-gradient(90deg, #f97316, #f59e0b, #84cc16);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}
.sub {
  color: #ef4444;
  font-size: .9rem;
}
.grid {
  display: grid;
  gap: 1rem;
  grid-template-columns: repeat(12, 1fr);
}
.col-12 { grid-column: span 12; }
.col-6 { grid-column: span 6; }
.col-4 { grid-column: span 4; }
.col-8 { grid-column: span 8; }
@media (max-width: 991px) {
  .col-6, .col-4, .col-8 { grid-column: span 12; }
}
canvas { max-height: 360px; }
</style>
</head>
<body class="p-3 p-md-4">

<!-- Navbar -->
<nav class="navbar navbar-dark mb-4">
  <div class="container-fluid">
    <span class="navbar-brand">📊 Retail Dashboard</span>
    <div>
      <span class="text-light small me-3">Hi, <?= htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></span>
      <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
    </div>
  </div>
</nav>

<div class="container-fluid">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <h2 class="mb-0 fw-bold text-dark">ภาพรวมยอดขาย</h2>
    <span class="sub">ข้อมูลจากฐานข้อมูล MySQL (s67160361)</span>
  </div>

  <!-- KPI -->
  <div class="grid mb-3">
    <div class="card p-3 col-4">
      <h5>ยอดขาย 30 วันล่าสุด</h5>
      <div class="kpi">฿<?= nf($kpi['sales_30d']) ?></div>
    </div>
    <div class="card p-3 col-4">
      <h5>จำนวนสินค้าที่ขาย</h5>
      <div class="kpi"><?= number_format((int)$kpi['qty_30d']) ?> ชิ้น</div>
    </div>
    <div class="card p-3 col-4">
      <h5>จำนวนผู้ซื้อทั้งหมด</h5>
      <div class="kpi"><?= number_format((int)$kpi['buyers_30d']) ?> คน</div>
    </div>
  </div>

  <!-- Charts -->
  <div class="grid">
    <div class="card p-3 col-8">
      <h5 class="mb-2">ยอดขายรายเดือน</h5>
      <canvas id="chartMonthly"></canvas>
    </div>
    <div class="card p-3 col-4">
      <h5 class="mb-2">สัดส่วนยอดขายตามหมวดสินค้า</h5>
      <canvas id="chartCategory"></canvas>
    </div>
    <div class="card p-3 col-6">
      <h5 class="mb-2">Top 10 สินค้าขายดี</h5>
      <canvas id="chartTopProducts"></canvas>
    </div>
    <div class="card p-3 col-6">
      <h5 class="mb-2">ยอดขายตามภูมิภาค</h5>
      <canvas id="chartRegion"></canvas>
    </div>
    <div class="card p-3 col-6">
      <h5 class="mb-2">วิธีการชำระเงิน</h5>
      <canvas id="chartPayment"></canvas>
    </div>
    <div class="card p-3 col-6">
      <h5 class="mb-2">ยอดขายรายชั่วโมง</h5>
      <canvas id="chartHourly"></canvas>
    </div>
    <div class="card p-3 col-12">
      <h5 class="mb-2">ลูกค้าใหม่ vs ลูกค้าเดิม (รายวัน)</h5>
      <canvas id="chartNewReturning"></canvas>
    </div>
  </div>
</div>

<script>
const monthly = <?= json_encode($monthly, JSON_UNESCAPED_UNICODE) ?>;
const category = <?= json_encode($category, JSON_UNESCAPED_UNICODE) ?>;
const region = <?= json_encode($region, JSON_UNESCAPED_UNICODE) ?>;
const topProducts = <?= json_encode($topProducts, JSON_UNESCAPED_UNICODE) ?>;
const payment = <?= json_encode($payment, JSON_UNESCAPED_UNICODE) ?>;
const hourly = <?= json_encode($hourly, JSON_UNESCAPED_UNICODE) ?>;
const newReturning = <?= json_encode($newReturning, JSON_UNESCAPED_UNICODE) ?>;
const toXY = (arr, x, y) => ({ labels: arr.map(o => o[x]), values: arr.map(o => parseFloat(o[y])) });

// สีสดใส
const colors = {
  orange: '#f97316',
  yellow: '#facc15',
  green: '#10b981',
  blue: '#3b82f6',
  pink: '#ec4899',
  purple: '#8b5cf6',
  red: '#ef4444',
  teal: '#14b8a6'
};

// ===== Monthly Sales =====
(() => {
  const {labels, values} = toXY(monthly, 'ym', 'net_sales');
  new Chart(document.getElementById('chartMonthly'), {
    type: 'line',
    data: { labels, datasets: [{
      label: 'ยอดขาย (บาท)',
      data: values,
      tension: .35,
      fill: true,
      borderColor: colors.orange,
      backgroundColor: 'rgba(249,115,22,0.25)',
      pointBackgroundColor: colors.red
    }] },
    options: {
      plugins: { legend: { labels: { color: '#111' } } },
      scales: { x: { ticks: { color: '#333' } }, y: { ticks: { color: '#333' } } }
    }
  });
})();

// ===== Category =====
(() => {
  const {labels, values} = toXY(category, 'category', 'net_sales');
  new Chart(document.getElementById('chartCategory'), {
    type: 'doughnut',
    data: { labels, datasets: [{
      data: values,
      backgroundColor: [colors.red, colors.orange, colors.yellow, colors.green, colors.blue, colors.purple]
    }] },
    options: { plugins: { legend: { position: 'bottom', labels: { color: '#111' } } } }
  });
})();

// ===== Top Products =====
(() => {
  const labels = topProducts.map(o => o.product_name);
  const qty = topProducts.map(o => parseInt(o.qty_sold));
  new Chart(document.getElementById('chartTopProducts'), {
    type: 'bar',
    data: { labels, datasets: [{ label: 'จำนวนชิ้น', data: qty, backgroundColor: colors.green }] },
    options: { indexAxis: 'y', plugins: { legend: { labels: { color: '#111' } } },
      scales: { x: { ticks: { color: '#333' } }, y: { ticks: { color: '#333' } } } }
  });
})();

// ===== Region =====
(() => {
  const {labels, values} = toXY(region, 'region', 'net_sales');
  new Chart(document.getElementById('chartRegion'), {
    type: 'bar',
    data: { labels, datasets: [{ label: 'ยอดขาย (บาท)', data: values, backgroundColor: colors.teal }] },
    options: { plugins: { legend: { labels: { color: '#111' } } },
      scales: { x: { ticks: { color: '#333' } }, y: { ticks: { color: '#333' } } } }
  });
})();

// ===== Payment =====
(() => {
  const {labels, values} = toXY(payment, 'payment_method', 'net_sales');
  new Chart(document.getElementById('chartPayment'), {
    type: 'pie',
    data: { labels, datasets: [{
      data: values,
      backgroundColor: [colors.red, colors.orange, colors.yellow, colors.green, colors.blue, colors.purple]
    }] },
    options: { plugins: { legend: { position: 'bottom', labels: { color: '#111' } } } }
  });
})();

// ===== Hourly =====
(() => {
  const {labels, values} = toXY(hourly, 'hour_of_day', 'net_sales');
  new Chart(document.getElementById('chartHourly'), {
    type: 'bar',
    data: { labels, datasets: [{ label: 'ยอดขาย (บาท)', data: values, backgroundColor: colors.pink }] },
    options: { plugins: { legend: { labels: { color: '#111' } } },
      scales: { x: { ticks: { color: '#333' } }, y: { ticks: { color: '#333' } } } }
  });
})();

// ===== New vs Returning =====
(() => {
  const labels = newReturning.map(o => o.date_key);
  const newC = newReturning.map(o => parseFloat(o.new_customer_sales));
  const retC = newReturning.map(o => parseFloat(o.returning_sales));
  new Chart(document.getElementById('chartNewReturning'), {
    type: 'line',
    data: {
      labels,
      datasets: [
        { label: 'ลูกค้าใหม่ (บาท)', data: newC, borderColor: colors.blue, fill: false },
        { label: 'ลูกค้าเดิม (บาท)', data: retC, borderColor: colors.purple, fill: false }
      ]
    },
    options: {
      plugins: { legend: { labels: { color: '#111' } } },
      scales: { x: { ticks: { color: '#333', maxTicksLimit: 12 } }, y: { ticks: { color: '#333' } } }
    }
  });
})();
</script>
</body>
</html>
