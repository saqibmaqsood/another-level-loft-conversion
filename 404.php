<?php
http_response_code(404);

$pageTitle = "Page Not Found (404) | Another Level Loft Conversions";
$pageDesc = "Sorry, the page you are looking for could not be found. Explore our loft conversion types, property guides, or book a free home survey.";
$activePage = "404";

ob_start();
include 'includes/header.php';
$headerHtml = ob_get_clean();
echo str_replace(
    ['href="css/', 'src="js/', 'src="images/'],
    ['href="/css/', 'src="/js/', 'src="/images/'],
    $headerHtml
);
?>

<main>
  <section class="section-padding bg-white border-bottom" style="padding:clamp(64px,9vw,110px) 0">
    <div class="container" style="max-width:760px;text-align:center">

      <div style="display:inline-flex;align-items:center;gap:8px;background:#F1F7EE;border:1px solid #DFEBD9;padding:5px 14px;border-radius:20px;color:#3E5C32;font-family:var(--font-sans);font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-bottom:20px">
        <span style="width:6px;height:6px;border-radius:50%;background:#6B8E5A;display:inline-block"></span>
        Error 404 &middot; Page Not Found
      </div>

      <h1 class="heading-h1" style="font-size:clamp(34px,5.5vw,56px);margin:0 0 18px;line-height:1.1">
        We couldn&rsquo;t find that page.
      </h1>

      <p style="font-size:16px;line-height:1.7;color:#5A5A54;max-width:560px;margin:0 auto 32px">
        The link you followed may be outdated, mistyped, or the page may have moved. Use the buttons below to get back on track or book your free loft survey.
      </p>

      <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-bottom:44px">
        <a href="/" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:8px;padding:13px 26px;background:#4F6B42;color:#FFFFFF;border-radius:6px;font-weight:600;text-decoration:none">
          &larr; Back to Homepage
        </a>
        <a href="/conversion-types" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:8px;padding:13px 24px;border:1px solid #D4D4CC;color:#1C1C1A;border-radius:6px;font-weight:600;text-decoration:none;background:#FFFFFF">
          View Conversion Types
        </a>
        <a href="/contact" class="btn btn-outline" style="display:inline-flex;align-items:center;gap:8px;padding:13px 24px;border:1px solid #D4D4CC;color:#1C1C1A;border-radius:6px;font-weight:600;text-decoration:none;background:#FFFFFF">
          Contact Us
        </a>
      </div>

      <div style="background:#FAF9F5;border:1px solid #E6E5DF;border-radius:10px;padding:24px 28px;text-align:left">
        <p style="font-family:var(--font-sans);font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6B8E5A;margin:0 0 14px">
          Popular Pages
        </p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px 20px;font-size:14.5px">
          <a href="/rear-dormer-conversion" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Rear Dormer Conversions</a>
          <a href="/velux-conversion" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Velux Conversions</a>
          <a href="/hip-to-gable-conversion" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Hip-to-Gable Conversions</a>
          <a href="/property-types" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Property Types Guide</a>
          <a href="/gallery" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Before &amp; After Gallery</a>
          <a href="/our-guarantee" style="color:#2C2C2A;text-decoration:none;font-weight:500">&rarr; Our 6-Year Guarantee</a>
        </div>
      </div>

    </div>
  </section>
</main>

<?php
ob_start();
include 'includes/footer.php';
$footerHtml = ob_get_clean();
echo str_replace(
    ['href="css/', 'src="js/', 'src="images/'],
    ['href="/css/', 'src="/js/', 'src="/images/'],
    $footerHtml
);
?>
