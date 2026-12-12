<?php

/**
 * Calls hook functions as a test or another function might.
 */
function calledbyname_helper() {
  call_user_func('calledbyname_user_login');
  \calledbyname_user_logout();
  return calledbyname_cron();
}
