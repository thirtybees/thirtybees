<button
  type="button"
  id="employee-password-reset-{$employee_password_reset_id|escape:'html':'UTF-8'}"
  class="btn btn-default employee-password-reset"
  data-url="{$employee_password_reset_url|escape:'html':'UTF-8'}"
  data-employee="{$employee_password_reset_id|escape:'html':'UTF-8'}"
>
  <i class="icon-envelope"></i>
  {l s='Send password reset link'}
</button>
<p class="help-block">
  {l s='The employee will choose a new password after confirming access to their registered email address.'}
</p>
<script>
  $(function () {
    var $button = $('#employee-password-reset-{$employee_password_reset_id|escape:'javascript':'UTF-8'}');
    $button.on('click', function () {
      if ($button.prop('disabled')) {
        return;
      }

      $button.prop('disabled', true);
      $.ajax({
        url: $button.data('url'),
        type: 'POST',
        dataType: 'json',
        data: {
          ajax: 1,
          action: 'sendPasswordReset',
          id_employee: $button.data('employee')
        }
      }).done(function (response) {
        if (response && response.success == 1) {
          showSuccessMessage(response.text);
        } else {
          showErrorMessage(response && response.text ? response.text : '{l s='The password reset email could not be sent.' js=1}');
        }
      }).fail(function () {
        showErrorMessage('{l s='The password reset email could not be sent.' js=1}');
      }).always(function () {
        $button.prop('disabled', false);
      });
    });
  });
</script>
