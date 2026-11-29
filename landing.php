<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/config/session.php';
require_once __DIR__ . '/backend/config/booking.php';

$loggedIn = isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
$bookingUrl = $loggedIn ? '/user/booking/booking.php' : '/user/login.php?next=booking';
$accountUrl = $loggedIn ? '/user/dashboard/index.php' : '/user/login.php';
$openingTime = substr(BOOKING_OPENING_TIME, 0, 5);
$closingTime = substr(BOOKING_CLOSING_TIME, 0, 5);
$currentYear = (new DateTimeImmutable('now', new DateTimeZone(BOOKING_TIMEZONE)))->format('Y');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#123f3a">
  <meta name="description" content="Pemon Barbershop — choose your grooming service and book online with transparent pricing and duration.">
  <title>Pemon Barbershop | Grooming Reservations</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/tailwind.css">
</head>
<body data-booking-url="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">
  <header class="site-header">
    <div class="nav-wrap">
      <a class="brand" href="/" aria-label="Pemon Barbershop, home">
        <span class="brand-mark">P</span>
        <span class="brand-name">PEMON <small>BARBERSHOP</small></span>
      </a>
      <button class="menu-toggle" id="menu-toggle" type="button" aria-expanded="false" aria-controls="main-nav" aria-label="Open navigation">
        <span class="material-symbols-outlined" aria-hidden="true">menu</span>
      </button>
      <nav class="main-nav" id="main-nav" aria-label="Main navigation">
        <a href="#layanan">Services</a>
        <a href="#cara-reservasi">How to Book</a>
        <a href="#jadwal">Schedule</a>
        <a href="#lokasi">Location</a>
      </nav>
      <div class="nav-actions">
        <a class="button button-primary button-small" href="<?= htmlspecialchars($accountUrl, ENT_QUOTES, 'UTF-8') ?>">
          <?= $loggedIn ? 'Dashboard' : 'Sign In' ?>
        </a>
        <a class="button button-primary button-small nav-book" href="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">Book Now</a>
      </div>
    </div>
  </header>

  <main>
    <div class="status-strip">
      <div class="landing-container status-inner">
        <span class="status-dot" aria-hidden="true"></span>
        <strong>Online booking available</strong>
        <span class="status-divider">·</span>
        <span>Booking hours <?= htmlspecialchars($openingTime, ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars($closingTime, ENT_QUOTES, 'UTF-8') ?> WIB</span>
        <span class="status-note">Slot capacity updated live from the reservation system</span>
      </div>
    </div>

    <section class="hero">
      <div class="landing-container hero-grid">
        <div class="hero-copy">
          <span class="eyebrow"><span class="material-symbols-outlined" aria-hidden="true">content_cut</span> Pemon Barbershop</span>
          <h1>Sharp cuts. Planned visits without the wait.</h1>
          <p>Choose your service, check the duration and price, then pick an available slot. Start your reservation online so your visit runs right on schedule.</p>
          <div class="hero-actions">
            <a class="button button-primary" href="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">Book a Reservation <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a>
            <a class="button button-light" href="#layanan">View Services</a>
          </div>
          <div class="hero-points" aria-label="Reservation information">
            <div><strong><?= htmlspecialchars($openingTime, ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars($closingTime, ENT_QUOTES, 'UTF-8') ?></strong><span>Available booking hours</span></div>
            <div><strong>Clear duration</strong><span>Shown for every service</span></div>
            <div><strong>Live schedule</strong><span>Capacity matches barbers on duty</span></div>
          </div>
        </div>
        <div class="hero-visual">
          <img src="https://lh3.googleusercontent.com/aida-public/AB6AXuB8Tf3Mg_yjXNRefjUlalyweYUYwunyj57MO9xO5fjieg6Rf3kt0cCpMDM5a0Ym9-3UOQeUcAoMbyABUD9HfTCWArme0eFAT_E1cIJw1lH5_nMJxsmWuLDcIci6IxOwCAh0lRaQqhisCt8DIHCr7axY9PsJfakFmEpf_CQ5YdJfIi0GnFVc5y-YqlpbhPHuFcepBLUpDubaCv6cxpZnORHpbVILnZ_gPBrOSz2NUms" alt="Pemon Barbershop grooming studio interior" fetchpriority="high">
          <div class="visual-caption"><span>PEMON BARBERSHOP</span><strong>Great grooming starts with a clear schedule.</strong></div>
          <div class="visual-badge"><span class="material-symbols-outlined" aria-hidden="true">schedule</span><span>Reserve based on available slots</span></div>
        </div>
      </div>
    </section>

    <section class="benefits section-muted" id="cara-reservasi">
      <div class="landing-container">
        <div class="section-heading heading-row">
          <div><span class="section-kicker">Booking experience</span><h2>Arrive with a clear plan</h2></div>
          <p>Pick your own service and preferred time. Pricing, duration, and live availability are shown upfront before you confirm.</p>
        </div>
        <div class="benefit-grid">
          <article class="benefit-card"><span class="material-symbols-outlined">event_available</span><h3>Pick a schedule</h3><p>Check hourly time slots and available capacity before choosing your visit time.</p></article>
          <article class="benefit-card"><span class="material-symbols-outlined">content_cut</span><h3>Choose a service</h3><p>Compare services, descriptions, pricing, and duration directly from our catalog.</p></article>
          <article class="benefit-card"><span class="material-symbols-outlined">receipt_long</span><h3>Manage reservations</h3><p>Once signed in, view upcoming appointments and your past visit history anytime.</p></article>
        </div>
      </div>
    </section>

    <section class="services section" id="layanan">
      <div class="landing-container">
        <div class="section-heading heading-row">
          <div><span class="section-kicker">Service catalog</span><h2>Choose the service you need</h2></div>
          <a class="text-link" href="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">Start booking <span aria-hidden="true">→</span></a>
        </div>
        <div class="service-grid" id="services-grid" aria-live="polite">
          <p class="loading-card">Loading services from catalog...</p>
        </div>
        <p class="section-footnote" id="services-note">Prices and durations are pulled from our active service catalog.</p>
      </div>
    </section>

    <section class="schedule section-muted" id="jadwal">
      <div class="landing-container">
        <div class="schedule-panel">
          <div class="section-heading heading-row">
            <div><span class="section-kicker">Slot availability</span><h2>See available slots today</h2><p class="section-description">Availability may change as bookings are made. Slots will be rechecked when you proceed to booking.</p></div>
            <div class="today-chip"><span class="material-symbols-outlined" aria-hidden="true">calendar_month</span><span id="today-label">Today · WIB</span></div>
          </div>
          <div class="slot-grid" id="slot-grid" aria-live="polite"><p class="slot-message">Loading schedule availability...</p></div>
          <div class="schedule-footer"><p id="availability-note">Available slots match the capacity of barbers on duty.</p><a class="button button-primary" href="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">Choose a Slot <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a></div>
        </div>
      </div>
    </section>

    <section class="steps section" id="tentang-pemon">
      <div class="landing-container steps-layout">
        <div><span class="section-kicker">How to book</span><h2>Three simple steps to your visit</h2><p class="section-description">Our booking flow lets you pick your service and preferred time before heading to the studio.</p></div>
        <ol class="step-list">
          <li><span>01</span><div><h3>Sign in or create an account</h3><p>Your account lets you save and manage all your reservations.</p></div></li>
          <li><span>02</span><div><h3>Choose a service &amp; time slot</h3><p>Review descriptions, duration, and pricing, then pick an available slot.</p></div></li>
          <li><span>03</span><div><h3>Confirm &amp; pay</h3><p>Complete payment and track your reservation status from your customer dashboard.</p></div></li>
        </ol>
      </div>
    </section>

    <section class="location section-muted" id="lokasi">
      <div class="landing-container location-panel">
        <div><span class="section-kicker">Visit our studio</span><h2>Pemon Barbershop</h2><p>Senopati Studio, South Jakarta</p><p class="section-description">Available booking hours: <?= htmlspecialchars($openingTime, ENT_QUOTES, 'UTF-8') ?>–<?= htmlspecialchars($closingTime, ENT_QUOTES, 'UTF-8') ?> WIB. Select a date and time slot on the booking page to view open schedules.</p></div>
        <a class="button button-primary" href="<?= htmlspecialchars($bookingUrl, ENT_QUOTES, 'UTF-8') ?>">Book Now <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span></a>
      </div>
    </section>
  </main>

  <a class="whatsapp-float" style="position:fixed;right:20px;bottom:20px;z-index:50;display:inline-flex;align-items:center;gap:8px;padding:12px 20px;border-radius:9999px;background:#25D366;color:#fff;font-size:14px;font-weight:700;box-shadow:0 10px 25px rgba(0,0,0,.18)" href="https://wa.me/6282313128282" target="_blank" rel="noopener noreferrer" aria-label="Chat with Pemon Barbershop on WhatsApp"><span aria-hidden="true">✆</span><span>WhatsApp</span></a>

  <footer class="site-footer">
    <div class="landing-container footer-inner"><a class="brand" href="/" aria-label="Pemon Barbershop"><span class="brand-mark">P</span><span class="brand-name">PEMON <small>BARBERSHOP</small></span></a><p>© <?= htmlspecialchars($currentYear, ENT_QUOTES, 'UTF-8') ?> Pemon Barbershop. Operating hours are in WIB.</p><a href="<?= htmlspecialchars($accountUrl, ENT_QUOTES, 'UTF-8') ?>"><?= $loggedIn ? 'Customer Dashboard' : 'Sign In' ?></a></div>
  </footer>
  <script src="/assets/js/landing.js" defer></script>
</body>
</html>
