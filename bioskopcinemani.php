<?php
session_start();
//==========OOP==========
class Cinema {
    private string $name;         // Encapsulation: private property
    protected string $type;
    protected int $price;
    public function __construct(string $name, string $type, int $price) {
        $this->name  = $name;
        $this->type  = $type;
        $this->price = $price;
    }
    // Getter & Setter
    public function getName(): string  { return $this->name; }
    public function getType(): string  { return $this->type; }
    public function getPrice(): int    { return $this->price; }
    public function setType(string $t) { $this->type  = $t; }
    public function setPrice(int $p)   { $this->price = $p; }
}
class Movie extends Cinema {              // Inheritance
    private string $title;
    private static array $times = [
        "08:00-09:40","10:00-11:40","13:00-14:40","15:00-16:40","19:00-20:40"
    ];
    public function __construct(string $title, string $type = "Reguler", int $price = 50000) {
        parent::__construct("Cinemani", $type, $price);
        $this->title = $title;
    }
    public function getTitle(): string      { return $this->title; }
    public function setTitle(string $t)     { $this->title = $t; }
    public static function getTimes(): array { return self::$times; }
}
class Booking {
    private string $code;
    private string $movie;
    private string $type;
    private int    $price;
    private array  $seats;
    private string $date;
    private string $time;

    public function __construct(string $movie, string $type, int $price, array $seats, string $date, string $time) {
        $this->code  = strtoupper(substr(md5(uniqid()), 0, 8));
        $this->movie = $movie;
        $this->type  = $type;
        $this->price = $price;
        $this->seats = $seats;
        $this->date  = $date;
        $this->time  = $time;
    }
    public function getCode(): string  { return $this->code; }
    public function getMovie(): string { return $this->movie; }
    public function getType(): string  { return $this->type; }
    public function getPrice(): int    { return $this->price; }
    public function getSeats(): array  { return $this->seats; }
    public function getDate(): string  { return $this->date; }
    public function getTime(): string  { return $this->time; }
    public function getTotal(): int    { return $this->price * count($this->seats); }
    public function setCode(string $c) { $this->code = $c; }
    public function toArray(): array   {
        return ['code'=>$this->code,'movie'=>$this->movie,'type'=>$this->type,
                'price'=>$this->price,'seats'=>$this->seats,'date'=>$this->date,'time'=>$this->time];
    }
}
class Payment {
    private Booking $booking;
    private string  $method;
    private bool    $refunded;

    public function __construct(Booking $booking, string $method, bool $refunded = false) {
        $this->booking  = $booking;
        $this->method   = $method;
        $this->refunded = $refunded;
    }
    public function getBooking(): Booking  { return $this->booking; }
    public function getMethod(): string    { return $this->method; }
    public function isRefunded(): bool     { return $this->refunded; }
    public function setRefunded(bool $r)   { $this->refunded = $r; }
    public function getMethodLabel(): string { return $this->method === 'qris' ? 'QRIS' : 'Cash'; }
}
// ╔══════════════════════════════════════════════╗
// ║               DATA & HELPERS                 ║
// ╚══════════════════════════════════════════════╝
$movies = [
    new Movie("Tunggu Aku Sukses"),
    new Movie("Ghost in the Cell"),
    new Movie("Ayah Ini Arahnya Kemana"),
    new Movie("Na Willa"),
    new Movie("Semua Akan Baik-Baik Saja"),
    new Movie("Dilan ITB 1997"),
];
$prices = ['Reguler' => 50000, 'VIP' => 100000];
$dates = [];
for ($i = 1; $i <= 3; $i++) $dates[] = date('Y-m-d', strtotime("+{$i} days"));
// Deterministic pre-booked seats per session key (simulates real bookings)
function getPreBooked(string $key): array {
    srand(crc32($key));
    $b = [];
    for ($i = 0; $i < 12; $i++) {
        $n = str_pad(rand(1, 50), 2, '0', STR_PAD_LEFT);
        if (!in_array($n, $b)) $b[] = $n;
    }
    srand();
    return $b;
}
function getAllBooked(string $key): array {
    return array_unique(array_merge(getPreBooked($key), $_SESSION['booked'][$key] ?? []));
}
// ╔══════════════════════════════════════════════╗
// ║                  ROUTING                     ║
// ╚══════════════════════════════════════════════╝
$page = $_GET['page'] ?? 'home';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'select_seats') {
        $seats = $_POST['seats'] ?? []; $movie = $_POST['movie'];
        $type  = $_POST['type'];        $date  = $_POST['date'];
        $time  = $_POST['time'];        $key   = "{$movie}_{$type}_{$date}_{$time}";
        if (!isset($_SESSION['booked']))       $_SESSION['booked'] = [];
        if (!isset($_SESSION['booked'][$key])) $_SESSION['booked'][$key] = [];
        $_SESSION['booked'][$key] = array_unique(array_merge($_SESSION['booked'][$key], $seats));
        $b = new Booking($movie, $type, $prices[$type], $seats, $date, $time);
        $_SESSION['pending'] = $b->toArray();
        session_write_close();
        header("Location: ?page=pay"); exit;
    }
    if ($action === 'pay') {
        $d = $_SESSION['pending'];
        $b = new Booking($d['movie'], $d['type'], $d['price'], $d['seats'], $d['date'], $d['time']);
        $b->setCode($d['code']);
        $p = new Payment($b, $_POST['method']);
        if (!isset($_SESSION['receipts'])) $_SESSION['receipts'] = [];
        $_SESSION['receipts'][$d['code']] = [...$d, 'method' => $p->getMethod(), 'refunded' => false];
        header("Location: ?page=receipt&code={$d['code']}"); exit;
    }
    if ($action === 'refund') {
        $code = $_POST['code'];
        if (isset($_SESSION['receipts'][$code]) && !$_SESSION['receipts'][$code]['refunded']) {
            $r   = $_SESSION['receipts'][$code];
            $key = "{$r['movie']}_{$r['type']}_{$r['date']}_{$r['time']}";
            if (isset($_SESSION['booked'][$key]))
                $_SESSION['booked'][$key] = array_values(array_diff($_SESSION['booked'][$key], $r['seats']));
            $_SESSION['receipts'][$code]['refunded'] = true;
        }
        header("Location: ?page=receipt&code={$code}"); exit;
    }
}
$selType  = $_GET['type']  ?? 'Reguler';
$selMovie = $_GET['movie'] ?? '';
$selDate  = $_GET['date']  ?? $dates[0];
$selTime  = $_GET['time']  ?? Movie::getTimes()[0];
$dayNames = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cinema-ni2 🎬</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',sans-serif;background:#061e33;color:#eee;min-height:100vh}
/* HEADER */
header{background:linear-gradient(135deg,#082742,#061e33);padding:14px 24px;display:flex;align-items:center;gap:12px;border-bottom:2px solid #156cb7;position:sticky;top:0;z-index:100}
header h1{font-size:1.7rem;color:#1a86e3;letter-spacing:3px;text-shadow:0 0 20px #1a86e3}
header span.tag{font-size:.75rem;background:#156cb7;padding:3px 8px;border-radius:10px;color:#fff;margin-left:4px}
/* LAYOUT */
.wrap{display:flex;min-height:calc(100vh - 55px)}
.sidebar{width:250px;background:#12102a;padding:18px;border-right:1px solid #1f2d44;flex-shrink:0;overflow-y:auto}
.main{flex:1;padding:24px;overflow-y:auto}
/* SIDEBAR */
.s-label{color:#125a9a;font-size:.75rem;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;font-weight:600}
.type-row{display:flex;gap:8px;margin-bottom:20px}
.tbtn{flex:1;padding:9px 6px;border:1.5px solid #1774c5;background:transparent;color:#aaa;border-radius:7px;cursor:pointer;font-size:.83rem;transition:all .2s}
.tbtn.on{background:#156cb7;color:#fff;border-color:#156cb7;box-shadow:0 0 12px #459de9}
.mbtn{display:block;padding:11px 12px;margin-bottom:7px;background:#1774c5;border-radius:8px;cursor:pointer;border:1px solid #1f2d44;color:#ccc;text-decoration:none;font-size:.87rem;transition:all .2s;line-height:1.3}
.mbtn:hover,.mbtn.on{background:#1f2d44;border-color:#156cb7;color:#1a86e3}
.mbtn .num{font-size:.7rem;color:#ededed;display:block}
/* SEAT PAGE */
.sh{margin-bottom:18px}
.sh h2{color:#1a86e3;font-size:1.3rem;margin-bottom:4px}
.sh p{color:#888;font-size:.85rem}
.sel-row{display:flex;gap:7px;flex-wrap:wrap;margin-bottom:14px}
.sbtn{padding:9px 14px;border:1.5px solid #1774c5;background:transparent;color:#999;border-radius:7px;cursor:pointer;font-size:.82rem;transition:all .2s;line-height:1.2}
.sbtn.on{background:#156cb7;color:#fff;border-color:#156cb7}
.screen-wrap{text-align:center;margin-bottom:22px}
.screen-lbl{color:#666;font-size:.72rem;letter-spacing:3px;margin-bottom:6px}
.screen-bar{height:6px;background:linear-gradient(90deg,transparent,#1a86e3,transparent);border-radius:3px;width:75%;margin:0 auto;box-shadow:0 4px 15px #9ccbf4}
.seat-grid{display:grid;grid-template-columns:repeat(10,38px);gap:5px;justify-content:center;margin-bottom:18px}
.seat{width:38px;height:34px;border-radius:6px 6px 3px 3px;border:none;font-size:.65rem;font-weight:700;cursor:pointer;transition:all .15s;position:relative}
.seat::before{content:'';display:block;height:3px;background:rgba(0,0,0,.25);border-radius:2px;margin:0 4px 2px}
.seat.av{background:#8a8a8a;color:#222}
.seat.av:hover{background:#1670be;color:#fff;transform:translateY(-2px);box-shadow:0 4px 10px #6c3fc566}
.seat.bk{background:#383838;color:#555;cursor:not-allowed}
.seat.sl{background:#156cb7;color:#fff;transform:translateY(-2px);box-shadow:0 4px 12px #6c3fc577}
.legend{display:flex;gap:18px;justify-content:center;margin-bottom:20px}
.lg{display:flex;align-items:center;gap:6px;font-size:.78rem;color:#999}
.lg-dot{width:20px;height:17px;border-radius:4px}
.paybar{display:flex;justify-content:space-between;align-items:center;background:#16102a;padding:14px 18px;border-radius:10px;border:1px solid #1f2d44}
.payinfo{font-size:.88rem;color:#aaa}
.payinfo strong{color:#1a86e3;font-size:1.05rem}
.paybtn{background:#156cb7;color:#fff;border:none;padding:11px 26px;border-radius:8px;cursor:pointer;font-size:.95rem;font-weight:700;transition:background .2s}
.paybtn:hover{background:#4f9dd5}
.paybtn:disabled{background:#2a2a2a;color:#555;cursor:not-allowed}
/* PAY PAGE */
.card{max-width:460px;margin:0 auto;background:#10172a;border-radius:12px;padding:26px;border:1px solid #1f2d44}
.card h2{color:#1a86e3;margin-bottom:18px;font-size:1.2rem}
.row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #1e1a35;font-size:.88rem;color:#ccc}
.row.tot{font-size:1.05rem;font-weight:700;color:#1a86e3;border-bottom:none;padding-top:12px}
.mrow{display:flex;gap:10px;margin:16px 0}
.mbut{flex:1;padding:13px;border:2px solid #1f2d44;background:#1774c5;color:#aaa;border-radius:8px;cursor:pointer;font-size:.9rem;text-align:center;transition:all .2s}
.mbut.on{border-color:#156cb7;color:#1a86e3;background:#1f2d44}
.qr-box{text-align:center;margin:12px 0;display:none}
.qr-img{width:130px;height:130px;background:repeating-conic-gradient(#000 0% 25%,#fff 0% 50%) 0 0/12px 12px;border-radius:6px;display:inline-block;margin-bottom:6px}
.cfmbtn{width:100%;background:#156cb7;color:#fff;border:none;padding:13px;border-radius:8px;cursor:pointer;font-size:.95rem;font-weight:700;margin-top:6px}
.cfmbtn:hover{background:#4f9dd5}
/* RECEIPT */
.rc{max-width:460px;margin:0 auto;background:#10172a;border-radius:12px;padding:26px;border:1px solid #1f2d44}
.rc-head{text-align:center;margin-bottom:22px}
.rc-head h2{color:#1a86e3;font-size:1.4rem}
.rc-code{background:#156cb7;color:#fff;padding:6px 18px;border-radius:18px;font-size:1.05rem;font-weight:700;letter-spacing:3px;display:inline-block;margin:8px 0}
.rc-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #1e1a35;font-size:.88rem;color:#ccc;align-items:flex-start}
.rc-row.tot{font-weight:700;color:#1a86e3;border-bottom:none;padding-top:12px}
.stag{background:#1f2d44;padding:2px 7px;border-radius:4px;font-size:.78rem;margin:2px}
.rfbtn{width:100%;background:#b03030;color:#fff;border:none;padding:12px;border-radius:8px;cursor:pointer;font-size:.9rem;margin-top:14px;font-weight:600}
.rfbtn:hover{background:#c04040}
.rf-done{background:#222;color:#777;padding:10px;border-radius:8px;text-align:center;margin-top:12px;font-size:.88rem}
.back{color:#1a86e3;text-decoration:none;display:inline-flex;align-items:center;gap:5px;margin-bottom:16px;font-size:.88rem}
.empty{display:flex;align-items:center;justify-content:center;height:55vh;flex-direction:column;gap:12px;opacity:.4}
.empty .ico{font-size:4rem}
</style>
</head>
<body>
<header>
  <span style="font-size:1.8rem">🎬</span>
  <h1>CINEMA-NI</h1>
  <span class="tag">Amba-rukmo Plaza</span>
</header>
<?php if ($page === 'home' || $page === 'seats'): ?>
<div class="wrap">
<!-- ── SIDEBAR ── -->
<div class="sidebar">
  <div class="s-label">Jenis Bioskop</div>
  <div class="type-row">
    <?php foreach(['Reguler','VIP'] as $t): ?>
    <button class="tbtn <?= $selType===$t?'on':'' ?>" onclick="setType('<?=$t?>')">
      <?= $t==='VIP'?'⭐ VIP':'🎟 Reguler' ?>
    </button>
    <?php endforeach; ?>
  </div>
  <div class="s-label">Daftar Film</div>
  <?php foreach ($movies as $i => $m): ?>
  <a href="?page=seats&movie=<?=urlencode($m->getTitle())?>&type=<?=$selType?>"
     class="mbtn <?= $selMovie===$m->getTitle()?'on':'' ?>">
    🎞 <?=htmlspecialchars($m->getTitle())?>
    <span class="num">Rp <?=number_format($prices[$selType],0,',','.')?></span>
  </a>
  <?php endforeach; ?>
</div>
<!-- ── MAIN ── -->
<div class="main">
<?php if ($page === 'home'): ?>
  <div class="empty">
    <div class="ico">🎬</div>
    <p>Pilih film di sebelah kiri untuk memesan tiket</p>
  </div>
<?php elseif ($page === 'seats' && $selMovie):
  $sKey     = "{$selMovie}_{$selType}_{$selDate}_{$selTime}";
  $allBooked = getAllBooked($sKey);
?>
  <div class="sh">
    <h2>🎞 <?=htmlspecialchars($selMovie)?></h2>
    <p><?=$selType?> &bull; Rp <?=number_format($prices[$selType],0,',','.')?>/kursi</p>
  </div>
  <div class="s-label">📅 Pilih Tanggal</div>
  <div class="sel-row">
    <?php foreach($dates as $d): ?>
    <button class="sbtn <?=$selDate===$d?'on':'' ?>" onclick="go('date','<?=$d?>')">
      <?=$dayNames[date('w',strtotime($d))]?><br><small><?=date('d M',strtotime($d))?></small>
    </button>
    <?php endforeach; ?>
  </div>
  <div class="s-label">🕐 Pilih Jam</div>
  <div class="sel-row">
    <?php foreach(Movie::getTimes() as $t): ?>
    <button class="sbtn <?=$selTime===$t?'on':'' ?>" onclick="go('time','<?=$t?>')">
      <?=$t?>
    </button>
    <?php endforeach; ?>
  </div>
  <div class="screen-wrap">
    <div class="screen-lbl">▬ LAYAR ▬</div>
    <div class="screen-bar"></div>
  </div>
  <div class="seat-grid">
    <?php for($i=1;$i<=50;$i++):
      $n  = str_pad($i,2,'0',STR_PAD_LEFT);
      $bk = in_array($n,$allBooked);
    ?>
    <button class="seat <?=$bk?'bk':'av'?>" data-seat="<?=$n?>"
            <?=$bk?'disabled':''?> onclick="toggleSeat(this)"><?=$n?></button>
    <?php endfor; ?>
  </div>
  <div class="legend">
    <div class="lg"><div class="lg-dot" style="background:#383838"></div>Sudah Dipesan</div>
    <div class="lg"><div class="lg-dot" style="background:#8a8a8a"></div>Tersedia</div>
    <div class="lg"><div class="lg-dot" style="background:#156cb7"></div>Dipilih</div>
  </div>
  <form method="POST" id="bForm">
    <input type="hidden" name="action"  value="select_seats">
    <input type="hidden" name="movie"   value="<?=htmlspecialchars($selMovie)?>">
    <input type="hidden" name="type"    value="<?=$selType?>">
    <input type="hidden" name="date"    value="<?=$selDate?>">
    <input type="hidden" name="time"    value="<?=$selTime?>">
    <div id="sInputs"></div>
    <div class="paybar">
      <div class="payinfo">
        <span id="cnt">0</span> kursi &nbsp;|&nbsp;
        Total: <strong id="tot">Rp 0</strong>
      </div>
      <button type="button" class="paybtn" id="payBtn" disabled onclick="prosesbayar()">💳 Bayar</button>
    </div>
  </form>
  <script>
  const PRICE = <?=$prices[$selType]?>;
  let sel = [];
  function toggleSeat(el){
    const s=el.dataset.seat;
    if(el.classList.contains('sl')){el.classList.replace('sl','av');sel=sel.filter(x=>x!==s);}
    else{el.classList.replace('av','sl');sel.push(s);}
    document.getElementById('cnt').textContent=sel.length;
    document.getElementById('tot').textContent='Rp '+(sel.length*PRICE).toLocaleString('id-ID');
    document.getElementById('payBtn').disabled=sel.length===0;
  }
  function prosesbayar(){
  if(!sel.length) return;
  const box = document.getElementById('sInputs');
  box.innerHTML = ''; // Kosongkan dulu
  
  sel.forEach(s => {
    const i = document.createElement('input');
    i.type = 'hidden';
    i.name = 'seats[]'; // Pastikan ada tanda kurung siku agar menjadi array di PHP
    i.value = s;
    box.appendChild(i);
  });
  // Beri jeda sangat singkat untuk memastikan DOM terupdate
  setTimeout(() => {
    document.getElementById('bForm').submit();
  }, 50);
}
  function go(k,v){const u=new URLSearchParams(location.search);u.set(k,v);location.search=u.toString();}
  function setType(t){const u=new URLSearchParams(location.search);u.set('type',t);location.search=u.toString();}
  </script>
<?php endif; ?>
</div><!-- .main -->
</div><!-- .wrap -->
<!-- ════════════════ PAY PAGE ════════════════ -->
<?php elseif($page==='pay'):
  $d=$_SESSION['pending']??null;
  if(!$d){header("Location:?page=home");exit;}
?>
<div class="main">
  <a href="?page=seats&movie=<?=urlencode($d['movie'])?>&type=<?=$d['type']?>" class="back">← Kembali Pilih Kursi</a>
  <div class="card">
    <h2>💳 Konfirmasi Pembayaran</h2>
    <div class="row"><span>Film</span><span><?=htmlspecialchars($d['movie'])?></span></div>
    <div class="row"><span>Jenis</span><span><?=$d['type']?></span></div>
    <div class="row"><span>Tanggal</span><span><?=date('d M Y',strtotime($d['date']))?></span></div>
    <div class="row"><span>Jam</span><span><?=$d['time']?></span></div>
    <div class="row"><span>Kursi</span><span><?=implode(', ',$d['seats'])?></span></div>
    <div class="row"><span>Harga/Kursi</span><span>Rp <?=number_format($d['price'],0,',','.')?></span></div>
    <div class="row"><span>Jml Kursi</span><span><?=count($d['seats'])?></span></div>
    <div class="row tot"><span>Total</span><span>Rp <?=number_format($d['price']*count($d['seats']),0,',','.')?></span></div>
    <form method="POST">
      <input type="hidden" name="action" value="pay">
      <div style="color:#888;font-size:.82rem;margin:14px 0 6px">Metode Pembayaran</div>
      <div class="mrow">
        <div class="mbut on" id="bcash" onclick="setM('cash')">💵 Cash</div>
        <div class="mbut"    id="bqris" onclick="setM('qris')">📱 QRIS</div>
      </div>
      <input type="hidden" name="method" id="mInput" value="cash">
      <div class="qr-box" id="qrBox">
        <div class="qr-img"></div>
        <div style="color:#888;font-size:.78rem">Scan QRIS untuk membayar</div>
      </div>
      <button class="cfmbtn" type="submit">✅ Bayar Sekarang</button>
    </form>
  </div>
</div>
<script>
function setM(m){
  document.getElementById('mInput').value=m;
  document.getElementById('bcash').className='mbut'+(m==='cash'?' on':'');
  document.getElementById('bqris').className='mbut'+(m==='qris'?' on':'');
  document.getElementById('qrBox').style.display=m==='qris'?'block':'none';
}
</script>
<!-- ════════════════ RECEIPT PAGE ════════════════ -->
<?php elseif($page==='receipt'):
  $code=$_GET['code']??'';
  $r=$_SESSION['receipts'][$code]??null;
  if(!$r){header("Location:?page=home");exit;}
  $b=new Booking($r['movie'],$r['type'],$r['price'],$r['seats'],$r['date'],$r['time']);
  $b->setCode($r['code']);
  $p=new Payment($b,$r['method'],$r['refunded']);
?>
<div class="main">
  <a href="?page=home" class="back">🏠 Halaman Utama</a>
  <div class="rc">
    <div class="rc-head">
      <?php if($p->isRefunded()): ?>
        <div style="font-size:2.5rem">❌</div>
        <h2 style="color:#c04040">Tiket Direfund</h2>
      <?php else: ?>
        <div style="font-size:2.5rem">✅</div>
        <h2>Pembayaran Berhasil!</h2>
      <?php endif; ?>
      <div class="rc-code"><?=$p->getBooking()->getCode()?></div>
      <div style="color:#666;font-size:.75rem">Kode Booking</div>
    </div>
    <div class="rc-row"><span>Film</span><span><?=htmlspecialchars($p->getBooking()->getMovie())?></span></div>
    <div class="rc-row"><span>Jenis Studio</span><span><?=$p->getBooking()->getType()?></span></div>
    <div class="rc-row"><span>Tanggal Tayang</span><span><?=date('d M Y',strtotime($p->getBooking()->getDate()))?></span></div>
    <div class="rc-row"><span>Jam Tayang</span><span><?=$p->getBooking()->getTime()?></span></div>
    <div class="rc-row">
      <span>Kursi</span>
      <span style="display:flex;flex-wrap:wrap;justify-content:flex-end;max-width:65%">
        <?php foreach($p->getBooking()->getSeats() as $s): ?><span class="stag"><?=$s?></span><?php endforeach; ?>
      </span>
    </div>
    <div class="rc-row"><span>Harga/Kursi</span><span>Rp <?=number_format($p->getBooking()->getPrice(),0,',','.')?></span></div>
    <div class="rc-row"><span>Jml Kursi</span><span><?=count($p->getBooking()->getSeats())?> kursi</span></div>
    <div class="rc-row tot"><span>Total</span><span>Rp <?=number_format($p->getBooking()->getTotal(),0,',','.')?></span></div>
    <div class="rc-row"><span>Metode</span><span><?=$p->getMethodLabel()?></span></div>
    <?php if($p->isRefunded()): ?>
      <div class="rf-done">🔄 Tiket ini telah direfund. Kursi sudah dibebaskan kembali.</div>
    <?php else: ?>
      <form method="POST" onsubmit="return confirm('Yakin ingin melakukan refund tiket ini?')">
        <input type="hidden" name="action" value="refund">
        <input type="hidden" name="code"   value="<?=$code?>">
        <button class="rfbtn">🔄 Refund Tiket</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
</body>
</html>