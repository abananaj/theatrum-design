<?php

/**
 * Site Manual — topic registry.
 *
 * Order here is reading order. Each topic may declare:
 *
 *   title    (required) Nav label and page heading.
 *   summary  One line, shown on the index and in the stub notice.
 *   key      true to badge it "start here" on the index.
 *   status   'stub' to force the placeholder even if a partial exists.
 *   screens  Reserved for attaching native help tabs to the screens a topic describes.
 *
 * Adding a topic: one entry here, one file at docs/topics/<slug>.php.
 * A declared topic with no file renders the "not written yet" notice, which
 * is how the full outline stays browsable while it is being filled in.
 */

if ( ! defined('ABSPATH')) {
  exit;
}

return [

  'start-here' => [
    'label'  => __('Start here', 'theatrum-design'),
    'topics' => [
      'how-to-use'      => [
        'title'   => __('How to use this manual', 'theatrum-design'),
        'summary' => __('What is in here, the five rules that matter most, and who to ask when you are stuck.', 'theatrum-design'),
        'key'     => true,
      ],
      'your-account'    => [
        'title'   => __('Your account and what you can do', 'theatrum-design'),
        'summary' => __('Administrators and Editors, what each can see, and keeping your login safe.', 'theatrum-design'),
      ],
      'admin-menu-tour' => [
        'title'   => __('A tour of the admin menu', 'theatrum-design'),
        'summary' => __('The sidebar is customised for this site — what each item is and where the surprises are.', 'theatrum-design'),
      ],
    ],
  ],

  'workflows'  => [
    'label'  => __('Common workflows', 'theatrum-design'),
    'topics' => [
      'workflow-new-season'               => [
        'title'   => __('Putting a whole season up', 'theatrum-design'),
        'summary' => __('Season, then productions, then credits, then events — in the order that causes the least trouble.', 'theatrum-design'),
        'key'     => true,
      ],
      'workflow-new-page'                 => [
        'title'   => __('Making a new page', 'theatrum-design'),
        'summary' => __('Parent, featured image, the shared page header, sections that build the page navigation, and linking it from its parent.', 'theatrum-design'),
        'key'     => true,
      ],
      'workflow-production-photos'        => [
        'title'   => __('Adding production photos', 'theatrum-design'),
        'summary' => __('Uploading a batch of photos, and the second step that actually puts them on the show page.', 'theatrum-design'),
      ],
      'workflow-production-post'          => [
        'title'   => __('Putting a blog post on a show\'s page', 'theatrum-design'),
        'summary' => __('Write the post, then link it to the production with one field.', 'theatrum-design'),
      ],
      'workflow-gallery-post'             => [
        'title'   => __('A photo gallery post', 'theatrum-design'),
        'summary' => __('A post made of production photos, and the category that unlocks the gallery field.', 'theatrum-design'),
      ],
      'workflow-auditions'                => [
        'title'   => __('Putting an audition up', 'theatrum-design'),
        'summary' => __('Creating the event, pointing it at the show it is casting, and adding the signup form.', 'theatrum-design'),
      ],
      'workflow-press-release-production' => [
        'title'   => __('A press release on a show', 'theatrum-design'),
        'summary' => __('What counts as a press release here, and how to attach one to a production.', 'theatrum-design'),
      ],
      'workflow-press-release-season'     => [
        'title'   => __('A season press release', 'theatrum-design'),
        'summary' => __('The same job on a season rather than a single show.', 'theatrum-design'),
      ],
      'workflow-event-form-page'          => [
        'title'   => __('A form page for an event', 'theatrum-design'),
        'summary' => __('Event sub-pages, and getting a WPForms form onto one.', 'theatrum-design'),
      ],
    ],
  ],

  'content'    => [
    'label'  => __('Putting content on the site', 'theatrum-design'),
    'topics' => [
      'adding-a-production'       => [
        'title'   => __('Adding a production', 'theatrum-design'),
        'summary' => __('The full walkthrough for putting a show on the site, start to finish.', 'theatrum-design'),
        'key'     => true,
        'screens' => ['production'],
      ],
      'titles'                    => [
        'title'   => __('Pretitle, short title and subtitle', 'theatrum-design'),
        'summary' => __('The three extra title fields, which cards use them, and what not to put in a title.', 'theatrum-design'),
      ],
      'production-credits'        => [
        'title'   => __('Cast and creative credits', 'theatrum-design'),
        'summary' => __('Using the Credits Manager on a production: Cast, Creative Team and Producers.', 'theatrum-design'),
        'key'     => true,
        'screens' => ['production'],
      ],
      'adding-events'             => [
        'title'   => __('Events and performance dates', 'theatrum-design'),
        'summary' => __('Creating events, linking them to a production, and handling two-date events.', 'theatrum-design'),
      ],
      'adding-an-artist'          => [
        'title'   => __('Adding an artist', 'theatrum-design'),
        'summary' => __('Headshots, bios, the links list, and how artist tags work.', 'theatrum-design'),
      ],
      'classes-venues-supporters' => [
        'title'   => __('Classes, venues and supporters', 'theatrum-design'),
        'summary' => __('The three smaller content types and the fields each one needs.', 'theatrum-design'),
      ],
      'blog-posts'                => [
        'title'   => __('Blog posts and news', 'theatrum-design'),
        'summary' => __('Writing a post, and linking it to a production or event.', 'theatrum-design'),
      ],
    ],
  ],

  'pages'      => [
    'label'  => __('Pages and layout', 'theatrum-design'),
    'topics' => [
      'editing-a-page'     => [
        'title'   => __('Editing a page', 'theatrum-design'),
        'summary' => __('Working with blocks, and the blocks that were built specifically for this site.', 'theatrum-design'),
      ],
      'patterns'           => [
        'title'   => __('Patterns — read this before you edit one', 'theatrum-design'),
        'summary' => __('Most patterns on this site are shared. Editing one changes every page that uses it.', 'theatrum-design'),
        'key'     => true,
        'screens' => ['edit-wp_block'],
      ],
      'home-page'          => [
        'title'   => __('The home page', 'theatrum-design'),
        'summary' => __('What each home page box shows, the Featured Post pin, and the two rows to move on each season.', 'theatrum-design'),
      ],
      'seasons-and-series' => [
        'title'   => __('Seasons and series', 'theatrum-design'),
        'summary' => __('How a season page is assembled and how to move the site on to a new season.', 'theatrum-design'),
      ],
    ],
  ],

  'blocks'     => [
    'label'  => __('Blocks', 'theatrum-design'),
    'topics' => [
      'blocks-meta'       => [
        'title'   => __('Meta Blocks', 'theatrum-design'),
        'summary' => __('The blocks that pull post, term and site-option field values onto a page.', 'theatrum-design'),
      ],
      'blocks-layout'     => [
        'title'   => __('Layout Blocks', 'theatrum-design'),
        'summary' => __('Carousels, tabs, popovers, tables and the other structural blocks.', 'theatrum-design'),
      ],
      'blocks-variations' => [
        'title'   => __('Production Blocks', 'theatrum-design'),
        'summary' => __('Performance dates, press quotes and credits, read from a show\'s Details and Credits.', 'theatrum-design'),
      ],
    ],
  ],

  'media'      => [
    'label'  => __('Images and media', 'theatrum-design'),
    'topics' => [
      'images-and-media' => [
        'title'   => __('Images and the media library', 'theatrum-design'),
        'summary' => __('Uploading, alt text, choosing the right size, and finding an image again later.', 'theatrum-design'),
      ],
    ],
  ],

  'settings'   => [
    'label'  => __('Sitewide settings', 'theatrum-design'),
    'topics' => [
      'site-options' => [
        'title'   => __('Site Options', 'theatrum-design'),
        'summary' => __('Staff and board listings and fallback images. The current season is set under Seasons → Season Settings.', 'theatrum-design'),
        'screens' => ['toplevel_page_site-options'],
      ],
      'forms'        => [
        'title'   => __('Forms and form entries', 'theatrum-design'),
        'summary' => __('Finding submissions, and making small changes to an existing form.', 'theatrum-design'),
      ],
    ],
  ],

  'trouble'    => [
    'label'  => __('When something looks wrong', 'theatrum-design'),
    'topics' => [
      'why-isnt-my-change-showing' => [
        'title'   => __('Why isn\'t my change showing?', 'theatrum-design'),
        'summary' => __('The usual causes, in the order they are worth checking.', 'theatrum-design'),
        'key'     => true,
      ],
      'things-not-to-touch'        => [
        'title'   => __('Things not to touch', 'theatrum-design'),
        'summary' => __('A short list of buttons that cause damage which is slow to undo.', 'theatrum-design'),
        'key'     => true,
      ],
      'accessibility'              => [
        'title'   => __('Accessibility', 'theatrum-design'),
        'summary' => __('Alt text, heading order, link text, and two checks you can run yourself.', 'theatrum-design'),
      ],
    ],
  ],

];
