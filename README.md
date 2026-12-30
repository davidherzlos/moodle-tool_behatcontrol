# Behat execution control (tool_behatcontrol)

[![Moodle Plugin CI](https://github.com/davidherzlos/moodle-tool_behatcontrol/actions/workflows/plugin-ci.yml/badge.svg?branch=master)](https://github.com/davidherzlos/moodle-tool_behatcontrol/actions/workflows/plugin-ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%20or%20later-blue)

## Contents

- [Introduction](#introduction)
- [Who is it for](#who-is-it-for)
- [Features](#features)
- [Requirements](#requirements)
- [Installing via uploaded ZIP file](#installing-via-uploaded-zip-file)
- [Installing manually](#installing-manually)
- [After installing: re-initialise Behat](#after-installing-re-initialise-behat)
- [Quick start](#quick-start)
- [Using the control bar](#using-the-control-bar)
- [Controlling a run from the terminal](#controlling-a-run-from-the-terminal)
- [Taking control from inside a feature](#taking-control-from-inside-a-feature)
- [Showing a feature to others](#showing-a-feature-to-others)
- [Troubleshooting](#troubleshooting)
- [Known limitations](#known-limitations)
- [Uninstalling](#uninstalling)
- [Contributing](#contributing)
- [How it was built](#how-it-was-built)
- [License](#license)


## Introduction

Watch a Behat run in the browser, and pause it, step through it or slow it down from a control bar on the
page itself.

![The control bar, held on a failed step over a Moodle course page](docs/screenshot.png)
A Behat scenario normally runs too fast to follow. With this plugin the run stops at its first step
and waits. A bar at the bottom of the browser shows which test is running, every step so far with
its time and result, and the step that comes next. You decide when it carries on.

## Who is it for

- **Plugin developers** who want to see what their Behat tests actually do in the browser, and stop at the
  step that fails.
- **QA testers** who move through a test step by step, look at the real page between steps, and need to
  find their way around long scenarios.
- **General users** who want to see how a feature works by watching the
  scenario that describes it, at their own pace.
- **Anyone learning Behat**, who can see what each step does to the page as it happens.

## Features

- **Pause and continue** a run, or **run one step at a time**.
- **Slow it down**, with a delay of up to 2 seconds before each step.
- **Set a breakpoint**: the run pauses at the first step that contains a text, or matches a regular
  expression.
- **Hold on failure**: when a step fails, the run waits on the failed page so you can look at it.
- **Follow the progress**: the test number, the step number out of the total, the time so far, and a log of
  the last 40 steps with their times and failure messages.
- **Control the run from a terminal** as well as from the browser.
- **Stop the whole run** from either place.

The plugin only acts when you switch it on for a run. It adds no settings, database tables or
capabilities to your site.

## Requirements

- Moodle 4.5 or later.
- A working Behat setup that drives a real browser through WebDriver: a local ChromeDriver or Selenium,
  Selenium in Docker, or [moodle-docker](https://github.com/moodlehq/moodle-docker). The plugin has been
  tested with Chrome.
- A way to see that browser while the run is going (see [Quick start](#quick-start)).
  With Docker, this usually needs one extra setting.
- Scenarios tagged `@javascript`. Scenarios without it run without a browser, so there is no page to show
  the bar on (see [Troubleshooting](#troubleshooting)).

## Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to _Site administration > Plugins > Install plugins_.
2. Upload the ZIP file with the plugin code. You should only be prompted to add extra details if your
   plugin type is not automatically detected.
3. Check the plugin validation report and finish the installation.

## Installing manually

The plugin can also be installed by putting the contents of this directory into

    {your/moodle/dirroot}/admin/tool/behatcontrol           # Moodle 4.5 and 5.0
    {your/moodle/dirroot}/public/admin/tool/behatcontrol    # Moodle 5.1 and later

Afterwards, log in to your Moodle site as an admin and go to _Site administration > Notifications_ to
complete the installation. Alternatively, you can run

    $ php admin/cli/upgrade.php --non-interactive

to complete the installation from the command line.

## After installing: re-initialise Behat

This step is easy to miss, and Behat runs won't start without it. Installing a plugin changes the list of
components that Behat checks when a run starts, so every run stops with _"Your behat test site is
outdated"_ until you run, from your Moodle folder:

    $ php admin/tool/behat/cli/init.php           # Moodle 4.5 and 5.0
    $ php public/admin/tool/behat/cli/init.php    # Moodle 5.1 and later

This reinstalls the Behat test site and registers the plugin's step definitions. Do it again after every
update of the plugin.

## Quick start

1. **Start the run** with `MOODLE_BEHAT_CONTROL=1` in front of the Behat command you already use
   (`init.php` prints one):

   ```bash
   MOODLE_BEHAT_CONTROL=1 vendor/bin/behat --config /var/www/behatdata/behatrun/behat/behat.yml \
       --tags="@mod_forum&&@javascript"
   ```

   The terminal confirms that control is on, and the run pauses at its first step.

2. **Open the browser the run is driving.** The bar is drawn in that browser, so you need to see it. How
   depends on where the browser runs; `wd_host` in the `$CFG->behat_profiles` of your `config.php` tells
   you: `localhost` usually means your own computer, and a container name such as `selenium` means Docker.

   - **On your own computer** (ChromeDriver, geckodriver or Selenium installed locally): the browser window
     opens on your screen by itself. If no window appears, Behat runs it headless: remove `--headless` from
     the browser arguments in `$CFG->behat_profiles` for the runs you want to watch.
   - **Selenium in Docker** (the official `selenium/standalone-chrome` image): publish port 7900 when you
     start the container, for example `docker run -p 4444:4444 -p 7900:7900 selenium/standalone-chrome`,
     then open <http://localhost:7900> in your own browser. The password is `secret`.
   - **[moodle-docker](https://github.com/moodlehq/moodle-docker)**: the browser view is off by default, and
     it is VNC, not a web page, so no URL shows it. Set the port and start (or restart) the containers:

     ```bash
     export MOODLE_DOCKER_SELENIUM_VNC_PORT=5900
     bin/moodle-docker-compose up -d
     ```

     Then connect a VNC viewer to `localhost:5900`, with the password `secret`. Any viewer works, such as
     RealVNC Viewer, Remmina on Linux, or Screen Sharing on macOS (`vnc://localhost:5900` in Finder's
     _Go > Connect to Server_).
   - **A server or CI with no screen**: there is no browser to look at, but a paused run can still be steered
     [from a terminal](#controlling-a-run-from-the-terminal).

3. **Press ▶ Play** on the bar at the bottom of the page, or use any of its other controls.

Without the variable, nothing changes: the run is not paused and no bar is shown. Because there is no
setting to leave switched on, a run started by a colleague or by CI is never affected.

## Using the control bar

| Control | What it does |
|---|---|
| `▶ Play` / `⏸ Pause` | Continue the run, or pause before the next step |
| `⏭ Run NEXT step` | Run the step marked `NEXT` in the log, then pause again |
| `Slow-mo` | Each click changes the delay before each step: off, 0.25s, 0.5s, 1s, 2s |
| `⏹ Stop run` | Stop the whole run at the next step. Needs a second click within 4 seconds |
| `⚙ More` | Shows the breakpoint field and the pause-on-failure switch |
| `– Hide` | Shrinks the bar to a small badge; the choice is remembered across pages |

**Breakpoints.** Type part of a step in the field under `⚙ More` and press Enter or `Set`, for example
`I press "Save changes"`. While the run is playing, it pauses at the first step that contains that text,
ignoring case. The field also accepts a regular expression, such as `^I (press|click)`. `Clear` removes the
breakpoint.

**Pause if a step fails.** When this is on, a failed step holds the run on the page where it failed, so you
can inspect it. Press `▶ Play` to carry on.

While a step is running, every control except Play/Pause is greyed out, and the bar lets clicks through to
the page underneath, so it never gets in the way of the test.

Stopping fails the current scenario. Add `--stop-on-failure` to your Behat command if you want the whole
run to end there.

## Controlling a run from the terminal

A second terminal can steer a run that is already going, with the same controls as the bar. From your
Moodle folder:

```bash
# Moodle 4.5 and 5.0
CONTROL=admin/tool/behatcontrol/cli/control.php
# Moodle 5.1 and later
CONTROL=public/admin/tool/behatcontrol/cli/control.php

php $CONTROL status
php $CONTROL play
php $CONTROL pause
php $CONTROL next
php $CONTROL speed=500
php $CONTROL break='I log in as'
php $CONTROL pauseonfail=1
php $CONTROL abort
```

`status` shows the state, the current scenario and step, and the result of the last step. Commands take
effect within a fraction of a second while the run is paused, or at the next step while it is playing. They
can't switch the control on: only `MOODLE_BEHAT_CONTROL=1` on the Behat command does that.

`php $CONTROL --help` lists every action.

## Taking control from inside a feature

To always stop at a particular point of a scenario, add this step where you want the run to pause:

```gherkin
And I take control of the behat run
```

It switches the control on and pauses there, even when the run was started without
`MOODLE_BEHAT_CONTROL=1`. The scenario needs the `@javascript` tag. Remove the step before committing the
feature, as it would pause every run, including CI.

## Showing a feature to others

A Behat scenario is a readable description of a feature, and with this plugin it becomes a demonstration
too:

1. A developer starts the scenario with `MOODLE_BEHAT_CONTROL=1`.
2. Everybody watches the browser (see [Quick start](#quick-start)), or a shared screen
   showing it.
3. `⏭ Run NEXT step` moves through the feature one step at a time, and the log shows each step in plain
   words. `Slow-mo` lets it play at a speed people can follow.
4. A breakpoint, or `I take control of the behat run`, jumps straight to the interesting part.

The run uses the Behat test site, with the data the scenario creates, so nothing touches a real site.

## Troubleshooting

**The bar doesn't appear.**

- Check that the command starts with `MOODLE_BEHAT_CONTROL=1`. The terminal shows _"Behat execution control
  is on"_ when it does.
- The scenario may have no `@javascript` tag. Those scenarios run without a browser, and the terminal says
  so: _"Behat control: "…" has no '@javascript' tag, so it runs without a browser…"_. They are never paused.
  Add `&&@javascript` to your tags to run only scenarios with a browser.
- The page may not be a Moodle page, such as a downloaded file. The terminal says so, and the run can still
  be controlled with `cli/control.php` until it reaches a Moodle page again.

**Behat says the test site is outdated.** Run Behat's `init.php` again (see
[After installing](#after-installing-re-initialise-behat) for the path in your Moodle version).

**The run seems frozen.** It is probably paused. Run `cli/control.php status` to see where, and
`cli/control.php play` to continue.

**After Ctrl+C, the next run opens no browser.** Ctrl+C ends Behat without closing its browser session, and
a Selenium node with a single slot then has no room for the next run. Selenium removes the session after 5
minutes on its own. To free it at once:

```bash
php admin/tool/behatcontrol/cli/control.php free-browser           # Moodle 4.5 and 5.0
php public/admin/tool/behatcontrol/cli/control.php free-browser    # Moodle 5.1 and later
```

Don't use it while a run is in progress, because it closes that run's browser too. To end a run you are
watching, use `⏹ Stop run` or `cli/control.php abort`, which let Behat close the browser properly.

## Known limitations

- The run can only pause between steps. A slow step finishes before a pause takes effect.
- While a native `alert()` or `confirm()` dialog is open, the browser runs no scripts, so the bar can't be
  updated. Those steps run without pausing, and the bar comes back afterwards.
- Screenshots taken by Behat when a step fails (faildumps) include the bar.
- The breakpoint field keeps the keyboard focus while you type in it, so set it while the run is paused. The
  buttons never take the focus.
- `cli/control.php` steers the main run. Parallel runs (`--parallel`) each keep their own state.

## Uninstalling

Uninstall the plugin under _Site administration > Plugins > Plugins overview_, then delete its folder from
your Moodle folder: `admin/tool/behatcontrol` in Moodle 4.5 and 5.0, `public/admin/tool/behatcontrol` in
Moodle 5.1 and later. Run Behat's `init.php` again afterwards (see
[After installing](#after-installing-re-initialise-behat)), for the same reason as when installing.

The plugin keeps no data in the database. Its only file is `behatcontrol.json` (or `behatcontrol1.json` and
so on for parallel runs), in the folder above the Behat data folder (`$CFG->behat_dataroot_parent` when that
is set). It is reset at the start of every run, and can be deleted whenever no run is in progress.

## Contributing

Bug reports, ideas and questions are welcome as
[GitHub issues](https://github.com/davidherzlos/moodle-tool_behatcontrol/issues). Pull requests go to the
`master` branch.

Before sending a change, run the same checks as continuous integration:

```bash
# Coding style (from your Moodle folder).
vendor/bin/phpcs --standard=moodle admin/tool/behatcontrol           # Moodle 4.5 and 5.0
vendor/bin/phpcs --standard=moodle public/admin/tool/behatcontrol    # Moodle 5.1 and later

# Unit tests, after initialising PHPUnit once.
php admin/tool/phpunit/cli/init.php           # Moodle 4.5 and 5.0
php public/admin/tool/phpunit/cli/init.php    # Moodle 5.1 and later
vendor/bin/phpunit --testsuite tool_behatcontrol_testsuite

# The bar's JavaScript (from the plugin folder): lint and build.
npx grunt amd
```

The bar is the AMD module `amd/src/controlbar-lazy.js`. After changing it, rebuild it with `npx grunt amd`
and commit `amd/build` together with `amd/src`. Purge Moodle's caches, or set `$CFG->cachejs = false`, or the
browser keeps the old bar.

## How it was built

This section records what was found while building the plugin, in roughly the order it came up, and what
each finding led to.

**The starting point.** Moodle already has a step, `And I pause`, that stops a run until you press Enter in
the terminal. It needs the feature file to be edited first, and the run can only be resumed from the
terminal. The aim was to pause any existing feature, unedited, and to control it from the page under test.

**Where PHP and the browser meet.** Behat calls hooks before and after every step. Before each step, the
plugin sends the run's state to the page and collects the clicks made on the bar since the last time. While
the run is paused, it repeats this every 0.2 seconds. The state stays on the PHP side; the bar only draws
what it is sent and queues clicks.

**A bar the tests can't find.** Moodle's steps look for elements with XPath and CSS selectors across the
whole page, so a bar in the page could change what they find. The bar is built inside a shadow root, which
those lookups don't enter, and it is added to the `<html>` element rather than `<body>`.

**Clicks blocked by the bar.** The first versions sat on top of the page, and Selenium refused to click
elements underneath them: _"element click intercepted … Other element would receive the click: <div
data-behat-control>"_. The bar now lets the mouse through everywhere except its own controls, and while a
step is running, only Play/Pause accepts clicks.

**The keyboard focus.** Clicking a button moved the focus out of the page, and steps that type into the
focused element started failing. The buttons now cancel the focus change when pressed. Later, the controls
were also taken out of the Tab order: the bar is hidden from screen readers, and accessibility checks such
as _"the page should meet accessibility standards"_ report focusable controls inside hidden content. Keyboard
steps in the tests also need to move through the page, not into the bar.

**Clicks during page changes.** A click made just as the test opens another page was lost with the old page.
Clicks are now queued in the browser's `localStorage`, which survives the page change until the next sync
collects them.

**A second way in.** When the browser view was unavailable, a paused run could not be resumed at all. The
state moved into a small file shared by the Behat run and a terminal script, `cli/control.php`. Each
parallel run has its own file, and the file is written whole, so a reader never sees half of it.

**Long pauses.** Selenium closes browser sessions that receive no commands for 5 minutes. The 0.2-second
polling while paused turned out to also keep the session alive.

**Ctrl+C.** Ending Behat with Ctrl+C leaves its browser session open, as PHP stops without any clean-up.
On a Selenium node with one slot, the next run then opens no browser. That led to `free-browser`.

**Scenarios without a browser.** Scenarios without `@javascript` run on a simulated browser with no page to
draw on. They are never paused, and the terminal explains why the bar is missing, once per scenario.

**Never switched on by accident.** The only switch is an environment variable on the Behat command, and
every run starts by resetting the state file, so a paused state or breakpoint left by an earlier run has no
effect. Behat starts the suite once per theme, so the reset is guarded to run only once.

**Never failing a test.** The bar's code runs inside the test run, so any error in it could fail a scenario
that is fine. The hooks catch those errors and let the step run as if the bar were not there. Stopping the
run is the one deliberate exception.

**Becoming a regular Moodle plugin.** The bar started as a standalone script injected into the page. It
became an AMD module, loaded with `require()` in the way Moodle's own Behat steps run JavaScript, and built
with Moodle's Grunt tasks. Its texts moved into language strings, which it loads before drawing itself. That
showed a timing problem: a sync carries the state from before the clicks it collects, so the bar now shows
the expected result of those clicks until PHP confirms it.

**How the code is organised.** The Behat class only holds the hooks and the step. Behind it, `controller`
runs the waiting loop, `rules` makes the decisions (when to pause, what a command changes), `progress`
counts steps and time, `mink_bar` talks to the browser, and `state` reads and writes the state file through
a storage interface. The parts that touch the outside world (browser, file, clock) can be replaced in unit
tests.

## License

2026 David OC

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General
Public License as published by the Free Software Foundation, either version 3 of the License, or (at your
option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the
implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License
for more details.

You should have received a copy of the GNU General Public License along with this program. If not, see
<https://www.gnu.org/licenses/>. The full text is in [LICENSE](LICENSE).
