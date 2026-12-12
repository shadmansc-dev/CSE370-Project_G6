<?php
// includes/footer.php — closes the layout opened in header.php (frontend only).
?>
<?php if (current_user()): ?>
    </div>  <!-- .content -->
  </div>    <!-- .main -->
</div>      <!-- .shell -->
<?php else: ?>
    </div>  <!-- .login-card -->
  </div>    <!-- .login-form -->
</div>      <!-- .login -->
<?php endif; ?>
</body>
</html>
