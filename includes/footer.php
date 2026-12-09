</div><!-- /.site-wrap -->
<?php if (empty($hide_footer)): ?>
<footer class="site-footer">
  <div class="container footer-grid">
    <div class="footer-col">
      <h3 class="footer-logo"><i class="fa-solid fa-utensils"></i> Tasty Bites</h3>
      <p>Serving fresh, flavorful food with love since day one. Dine in, order online, or book your table — we've got you covered.</p>
      <div class="footer-social">
        <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
        <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
        <a href="#" aria-label="Twitter"><i class="fa-brands fa-twitter"></i></a>
        <a href="#" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
      </div>
    </div>

    <div class="footer-col">
      <h4>Quick Links</h4>
      <ul class="footer-links">
        <li><a href="<?php echo isset($base) ? $base : ''; ?>index.php"><i class="fa-solid fa-chevron-right"></i> Home</a></li>
        <li><a href="<?php echo isset($base) ? $base : ''; ?>menu.php"><i class="fa-solid fa-chevron-right"></i> Menu</a></li>
        <li><a href="<?php echo isset($base) ? $base : ''; ?>reservation.php"><i class="fa-solid fa-chevron-right"></i> Reservation</a></li>
        <li><a href="<?php echo isset($base) ? $base : ''; ?>my_orders.php"><i class="fa-solid fa-chevron-right"></i> My Orders</a></li>
        <li><a href="<?php echo isset($base) ? $base : ''; ?>login.php"><i class="fa-solid fa-chevron-right"></i> Login</a></li>
      </ul>
    </div>

    <div class="footer-col">
      <h4>Opening Hours</h4>
      <ul class="footer-links">
        <li><i class="fa-regular fa-clock"></i> Mon - Fri: 11:00 AM - 11:00 PM</li>
        <li><i class="fa-regular fa-clock"></i> Sat - Sun: 10:00 AM - 12:00 AM</li>
        <li><i class="fa-solid fa-truck-fast"></i> Delivery until 10:30 PM daily</li>
      </ul>
    </div>

    <div class="footer-col">
      <h4>Contact Us</h4>
      <ul class="footer-links">
        <li><i class="fa-solid fa-location-dot"></i> 123 Food Street, Ahmedabad, Gujarat</li>
        <li><i class="fa-solid fa-phone"></i> +91 98765 43210</li>
        <li><i class="fa-solid fa-envelope"></i> contact@tastybites.com</li>
      </ul>
    </div>
  </div>

  <div class="footer-bottom">
    <div class="container footer-bottom-inner">
      <p>&copy; <?php echo date('Y'); ?> Tasty Bites Restaurant. All Rights Reserved.</p>
      <p>Designed &amp; Developed By Kinjal and Bhoomi.</p>
    </div>
  </div>
</footer>
<?php endif; ?>
<script src="<?php echo isset($base) ? $base : ''; ?>assets/js/main.js<?php echo asset_v('assets/js/main.js'); ?>"></script>
</body>
</html>
