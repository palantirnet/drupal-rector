<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

/**
 * Implements hook_mail_alter().
 */
function filedocblocknowrapper_mail_alter(array &$message)
{
    $message['headers']['X-Filedocblock'] = 'set';
}

/**
 * Implements hook_cron().
 */
function filedocblocknowrapper_cron()
{
    \Drupal::state()->set('filedocblocknowrapper', 1);
}

/**
 * Helper that stays procedural.
 */
function filedocblocknowrapper_helper()
{
    return 1;
}
?>
-----
<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

/**
 * Helper that stays procedural.
 */
function filedocblocknowrapper_helper()
{
    return 1;
}
?>
