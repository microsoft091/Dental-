(function () {
  var menuToggle = document.getElementById('menuToggle');
  var navMobile = document.getElementById('navMobile');

  function setExpanded(isOpen) {
    if (menuToggle) {
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }
  }

  if (menuToggle && navMobile) {
    menuToggle.addEventListener('click', function () {
      var isOpen = navMobile.classList.toggle('open');
      setExpanded(isOpen);
    });

    var navLinks = navMobile.querySelectorAll('a');
    navLinks.forEach(function (link) {
      link.addEventListener('click', function () {
        navMobile.classList.remove('open');
        setExpanded(false);
      });
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        navMobile.classList.remove('open');
        setExpanded(false);
      }
    });
  }


  var modeButtons = document.querySelectorAll('.mode-pill');
  if (modeButtons.length) {
    modeButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        modeButtons.forEach(function (item) { item.classList.remove('active'); });
        button.classList.add('active');
      });
    });
  }

  var timeOptions = document.querySelectorAll('.time-option input[type="radio"]');
  if (timeOptions.length) {
    timeOptions.forEach(function (input) {
      input.addEventListener('change', function () {
        document.querySelectorAll('.time-option').forEach(function (wrap) {
          wrap.classList.remove('active');
        });
        var container = input.closest('.time-option');
        if (container) {
          container.classList.add('active');
        }
      });
    });
  }

  var year = document.getElementById('currentYear');
  if (year) {
    year.textContent = String(new Date().getFullYear());
  }
})();