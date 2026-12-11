<?php

/**
 * Calls a hook function directly, as a test or another function might.
 */
function calledbyname_helper() {
  return calledbyname_cron();
}
