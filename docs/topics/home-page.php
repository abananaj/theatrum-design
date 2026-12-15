<?php

/**
 * Site Manual topic: the home page.
 */

if ( ! defined('ABSPATH')) {
  exit;
}

?>

<p class="ct-manual__intro">
  The home page is an ordinary page — <strong>Pages → Home</strong> — built from a grid of boxes,
  each holding a <strong>Query Loop</strong> that picks a show, event or post by itself. Almost all
  of it keeps itself up to date from production and event dates. Two rows need a hand once a year.
</p>

<?php chance_manual_go('post.php?post=4&action=edit', 'Edit the home page'); ?>

<h2>What each box shows</h2>

<p>
  Every box is named in the editor's <strong>List View</strong> (the stacked-lines icon at the top
  left), which is the easiest way to find one.
</p>

<ul>
  <li><strong>Onstage</strong> — the Main or Holiday show running now, or the next one to open if nothing is running.</li>
  <li><strong>Next Up</strong> — the show after that one. It only looks at the seasons ticked in its Season filter.</li>
  <li><strong>OTR 1–4</strong> — the next four upcoming OTR readings, one per box. A box with nothing left to show stays empty until new readings are added.</li>
  <li><strong>Next Season 1–4</strong> — the first four shows of the season named in each box's Season filter, in opening-date order.</li>
  <li><strong>Featured</strong> — the next upcoming event.</li>
  <li><strong>Visiting</strong> — Visiting Company productions that have not closed yet.</li>
  <li><strong>Blog</strong> and <strong>Conservatory</strong> — the latest post and the classes.</li>
</ul>

<p>
  A show only reaches these boxes if it has the right <strong>Series</strong> and
  <strong>Season</strong>, and correct <strong>opening and closing dates</strong>. If a show is
  missing from the home page, check those on the production before touching the home page.
</p>

<h2>The two settings that decide a box</h2>

<p>
  Select the Query Loop inside a box (List View helps) and look in the block settings sidebar:
</p>

<ul>
  <li>
    <strong>Filters → Taxonomies</strong> — the <strong>Series</strong> and <strong>Season</strong>
    the box draws from.
  </li>
  <li>
    <strong>Post Selection</strong> — <strong>Show</strong> (currently running, upcoming, past, or
    all) and <strong>Offset</strong>, which is how the boxes in a row avoid repeating each other:
    Next Season 1 has offset 0, Next Season 2 has offset 1, and so on. Leave the offsets alone.
  </li>
</ul>

<div class="notice notice-warning inline ct-manual__warning">
  <p>
    <strong>Featured Post pins a box to one show, forever.</strong> Post Selection has a
    <strong>Featured Post</strong> option that overrides the dates, so the box keeps showing that show
    after it has closed. Use it only for a short campaign, and set it back to
    <strong>None — use date selection</strong> afterwards. Stale pins are the usual reason the home
    page shows a show that has already ended.
  </p>
</div>

<h2>Once a year: moving the season rows on</h2>

<p>
  Do this when the new season's shows have been added, alongside the rest of
  <?php chance_manual_see('seasons-and-series', 'moving the site on to a new season'); ?>.
</p>

<ul class="ct-manual__rules">
  <li>
    <strong>1. Next Season 1–4:</strong> in each box's Query Loop, under <strong>Filters →
    Season</strong>, replace the old season with the new upcoming one. All four boxes need the same
    season.
  </li>
  <li>
    <strong>2. Next Up:</strong> its Season filter should hold the current season and the next one,
    so it can reach across the turn of the year. Add the new season and remove the oldest.
  </li>
  <li>
    <strong>3. Save, then check the home page</strong> logged out (or in a private window). If a box is
    empty, the season or dates on the productions are the first thing to check.
  </li>
</ul>

<p>
  Onstage, OTR, Featured and Visiting follow dates only, so they need nothing at the turn of a
  season.
</p>
