(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.privateMessageEnhance = {
    attach: function (context, settings) {
      // Collapsible recipients
      once('pm-recipients-toggle', '.pm-recipients-header', context).forEach(function (header) {
        header.addEventListener('click', function (e) {
          // Don't toggle if clicking on a checkbox
          if (e.target.type === 'checkbox') return;
          
          const wrapper = header.closest('.pm-recipients-wrapper');
          wrapper.classList.toggle('collapsed');
          
          // Save state
          localStorage.setItem('pm_recipients_collapsed', wrapper.classList.contains('collapsed'));
        });
        
        // Restore state
        const wrapper = header.closest('.pm-recipients-wrapper');
        if (localStorage.getItem('pm_recipients_collapsed') === 'true') {
          wrapper.classList.add('collapsed');
        }
      });

      // Update selected count
      once('pm-checkbox-count', '.pm-recipients-content', context).forEach(function (content) {
        const checkboxes = content.querySelectorAll('input[type="checkbox"]');
        const countSpan = content.closest('.pm-recipients-wrapper').querySelector('#pm-selected-count');
        
        function updateCount() {
          const checked = content.querySelectorAll('input[type="checkbox"]:checked').length;
          if (countSpan) {
            countSpan.textContent = checked + ' selected';
            countSpan.classList.toggle('has-selection', checked > 0);
          }
        }
        
        checkboxes.forEach(function (checkbox) {
          checkbox.addEventListener('change', updateCount);
        });
        
        // Initial count
        updateCount();
      });
    }
  };

})(Drupal, once);
