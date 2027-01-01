<?php

/**
 * "Getting started" panel on the Post Forms list (BFE\GettingStarted::render)
 *
 * @var array $panel see BFE\GettingStarted::steps()
 */

use BFE\GettingStarted;

defined('ABSPATH') || exit;

$done = $panel['done'];
$done_count = count(array_filter($done));
$current = array_search(false, $done, true);
$form_url = admin_url('admin.php?page=fe-post-forms&action=edit&id=' . (int) $panel['form_id']);
$page_url = $panel['page_id'] ? (string) get_permalink($panel['page_id']) : '';
/* Translators: %s: name of the box with the form fields on the post edit screen */
$fields_box = sprintf(__('Custom field values are in the "%s" box below the editor.', 'front-editor'), __('FUS Form Data', 'front-editor'));

// Step 1: who can submit
if (!$panel['form_id']) {
  $who_text = __('Add a form first.', 'front-editor');
  $who_actions = [['link' => admin_url('admin.php?page=fe-post-forms&action=add-new'), 'label' => __('Add Form', 'front-editor')]];
} elseif (!$done['who']) {
  $who_text = __('Only logged-in users can use the form now. If visitors post without an account, their posts wait for your review and you get an email.', 'front-editor');
  $who_actions = [
    ['post' => 'guests', 'label' => __('Let visitors post without an account', 'front-editor')],
    ['link' => GettingStarted::action_url('members'), 'label' => __('Only logged-in users', 'front-editor'), 'plain' => true],
  ];
} else {
  if ($panel['reviewed']) {
    $who_text = __('Visitors can post without an account. Their posts wait for your review and you get an email.', 'front-editor');
  } elseif ($panel['guests']) {
    $who_text = __('Visitors can post without an account. Check the post status and notifications in the form settings.', 'front-editor');
  } else {
    $who_text = __('Only logged-in users can submit.', 'front-editor');
  }
  $who_actions = [['link' => $form_url, 'label' => __('Form settings', 'front-editor'), 'plain' => true]];
}

// Step 2: the page with the form
$page_actions = [];
if ($page_url) {
  $page_text = __('Open it in a private window to see what a visitor sees.', 'front-editor');
  $page_actions = [['link' => $page_url, 'label' => __('Open page', 'front-editor'), 'new_tab' => true]];
} elseif ($panel['form_id']) {
  $page_text = __('The form is not on a published page yet.', 'front-editor');
  $page_actions = [['post' => 'create_page', 'label' => __('Create page', 'front-editor')]];
} else {
  $page_text = __('Add a form first.', 'front-editor');
}

// Step 3: a post through the form
$test_actions = [];
if ($done['test']) {
  $test_text = __('A post came in through your form.', 'front-editor');
} elseif ($page_url) {
  $test_text = __('Fill in your form and send one post.', 'front-editor');
  $test_actions = [['link' => $page_url, 'label' => __('Open the form', 'front-editor'), 'new_tab' => true]];
} else {
  $test_text = __('Create the form page first, then send one post.', 'front-editor');
}

// Step 4: find it in wp-admin
$publish_actions = [];
if (!$panel['post_id']) {
  $publish_text = __('Your test post will show up here.', 'front-editor');
} else {
  $ask = get_post_status($panel['post_id']) === 'pending'
    ? __('Open the post and publish it.', 'front-editor')
    : __('Open the post to check it.', 'front-editor');
  $publish_text = $done['publish'] ? $fields_box : $ask . ' ' . $fields_box;
  $publish_actions = [['link' => GettingStarted::action_url('open_post'), 'label' => __('Open the post', 'front-editor')]];
}

$steps = [
  'who'     => [__('Choose who can submit', 'front-editor'), $who_text, $who_actions],
  'page'    => [__('Your form page', 'front-editor'), $page_text, $page_actions],
  'test'    => [__('Send a test post', 'front-editor'), $test_text, $test_actions],
  'publish' => [__('Find and publish it', 'front-editor'), $publish_text, $publish_actions],
];
?>
<div class="fus-gs">
  <div class="fus-gs-header">
    <?php if ($done_count === count($done)) : ?>
      <h2><?php esc_html_e("You're all set", 'front-editor'); ?></h2>
    <?php else : ?>
      <h2><?php esc_html_e('Getting started', 'front-editor'); ?></h2>
      <span class="fus-gs-progress">
        <?php
        /* Translators: 1: number of finished steps, 2: number of steps */
        echo esc_html(sprintf(__('%1$d of %2$d done', 'front-editor'), $done_count, count($done)));
        ?>
      </span>
    <?php endif; ?>
    <a class="fus-gs-hide" href="<?php echo esc_url(GettingStarted::action_url('hide')); ?>"><?php esc_html_e('Hide', 'front-editor'); ?></a>
  </div>

  <?php if ($done_count === count($done)) : ?>
    <p class="fus-gs-all-set">
      <?php esc_html_e('Your form takes posts and you know where to find them.', 'front-editor'); ?>
      <a href="<?php echo esc_url(GettingStarted::DOCS_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('Read the docs', 'front-editor'); ?></a>
    </p>
  <?php else : ?>
    <ol class="fus-gs-steps">
      <?php
      $number = 0;
      foreach ($steps as $key => [$title, $text, $actions]) :
        $number++;
        ?>
        <li class="fus-gs-step fus-gs-step-<?php echo esc_attr($key); ?><?php echo $done[$key] ? ' is-done' : ''; ?>">
          <span class="fus-gs-mark" aria-hidden="true"><?php echo $done[$key] ? '<span class="dashicons dashicons-yes-alt"></span>' : (int) $number; ?></span>
          <div class="fus-gs-body">
            <h3>
              <?php echo esc_html($title); ?>
              <?php if ($done[$key]) : ?>
                <span class="screen-reader-text"><?php esc_html_e('Done', 'front-editor'); ?></span>
              <?php endif; ?>
            </h3>
            <p><?php echo esc_html($text); ?></p>
            <?php if ($actions) : ?>
              <div class="fus-gs-actions">
                <?php
                foreach ($actions as $action) :
                  // one primary button: the first step that is not done
                  $class = !empty($action['plain']) ? '' : ($current === $key ? 'button button-primary' : 'button');
                  if (isset($action['post'])) :
                    ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                      <input type="hidden" name="action" value="<?php echo esc_attr(GettingStarted::ACTION); ?>">
                      <input type="hidden" name="do" value="<?php echo esc_attr($action['post']); ?>">
                      <?php wp_nonce_field(GettingStarted::ACTION, '_wpnonce', false); ?>
                      <button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($action['label']); ?></button>
                    </form>
                  <?php else : ?>
                    <a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url($action['link']); ?>"<?php echo empty($action['new_tab']) ? '' : ' target="_blank" rel="noopener"'; ?>><?php echo esc_html($action['label']); ?></a>
                    <?php
                  endif;
                endforeach;
                ?>
              </div>
            <?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</div>
