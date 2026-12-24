# Behat execution control (tool_behatcontrol)

Play, pause and single-step a Behat run from inside the browser it's driving.

```
 PAUSED  Paused — waiting for you                   Test 2 · Step 8 of 14 · 12s
 ████████████████████████████░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░
 TEST:  Using an inplace editable updates the name of an activity   feature:24
 ┌──────────────────────────────────────────────────────────────────────────┐
 │ ✓  4  And I am on "Course 1" course homepage with editing mode on   2.6s │
 │ ✓  5  When I set the field "Edit title" ... to "Coursework submis…" 1.4s │
 │ ✓  6  Then I should see "Coursework submission"                    0.22s │
 │ ✗  7  And I should not see "My first assignment"                   6.05s │
 │       "My first assignment" text was found in the page                   │
 │ ▸  8  But I should see "My first forum"                                  │
 └──────────────────────────────────────────────────────────────────────────┘
 [▶ Play] [⏭ Run NEXT step] [Slow-mo: off] [⏹ Stop run] [⚙ More] [– Hide]
```

## Why this exists

Normally a scenario blurs past and all you get is a row of dots in the terminal. This freezes it
wherever you want, shows every step that's run so far with its timing, and lets you walk forward one
line at a time while poking at the real page.

Core already has `And I pause`, but it reads from the terminal and you have to edit the feature file
first. This works on any feature you already have, unedited, and it's driven from the page rather than
the console.

## Requirements

- Moodle 4.5 (2024100700) or later.
- A working Behat setup with a real browser — Selenium and Chrome or Firefox. The bar is drawn in the
  browser, so it does nothing without one.
- Nothing else. No database tables, no settings, no capabilities.

### Folder paths

Paths in this file use the Moodle 4.5 layout. If your Moodle has a `public` folder (Moodle 5.1 and later),
put `public/` in front of `admin/tool/` wherever it appears. For example, `admin/tool/behatcontrol` becomes
`public/admin/tool/behatcontrol`. Other paths, such as `admin/cli/upgrade.php`, stay the same. "Your Moodle
folder" means the top folder, the one that contains `public`.

## Installation

### Installing via uploaded ZIP file

1. Log in to your Moodle site as an admin and go to _Site administration > Plugins > Install plugins_.
2. Upload the ZIP file. You should only be prompted to add extra details if your plugin type is not
   automatically detected.
3. Check the plugin validation report and finish the installation.

### Installing manually

Put the contents of this directory into

    {your/moodle/folder}/admin/tool/behatcontrol

then either visit _Site administration > Notifications_ as an admin, or run

    $ php admin/cli/upgrade.php

### Re-initialise the Behat site

This step is easy to miss and nothing works without it. Adding the plugin changes the component
versions hash, which Behat checks when a run starts, so every run refuses to start with *"Your behat
test site is outdated"* until you run:

    $ php admin/tool/behat/cli/init.php

That drops and reinstalls the Behat test site and regenerates `behat.yml`, which is also what registers
this plugin's step definitions.

## Usage

Put one environment variable in front of whatever command you already use:

```bash
MOODLE_BEHAT_CONTROL=1 vendor/bin/behat --config /var/www/behatdata/behatrun/behat/behat.yml \
    --tags="@mod_forum&&@javascript" --suite=default --format=pretty
```

The run stops on its first step and waits for you. Watch it at <http://localhost:7900> (noVNC, password
`secret`), or wherever `MOODLE_DOCKER_SELENIUM_VNC_PORT` points.

Leave the variable off and the bar stays off: nothing is drawn in the browser and no step is paused. The
plugin still resets its small state file (`behatcontrol.json`) when a run starts, so that nothing is left
over from an earlier one. There's no setting anywhere, which is the point: you can't accidentally leave it
armed for a colleague or for CI.

Slow-mo, breakpoints and pause-on-fail live on the bar itself. You're parked on step 1 anyway, so set
them there before you press play.

You can also hand over control from inside a feature (needs `@javascript`):

```gherkin
And I take control of the behat run
```

### It only appears in @javascript scenarios

No `@javascript` tag means no browser at all — Behat runs those on browserkit, so there's no page to
draw on and nothing to pause. If you run something like `--tags="@mod_page"` you'll get a mix, and the
non-JS ones may well go first, which looks exactly like the plugin being broken. It says so when it
happens:

```
Behat control: "A student can complete a page resource by viewing it" has no '@javascript' tag, so it
runs without a browser and the control bar cannot be shown.
```

Those scenarios are never paused, so enabling this can't hang them. Add `&&@javascript` to your tags if
you only want the ones the bar works in.

### The buttons

| Control | What it does |
|---|---|
| `▶ Play` / `⏸ Pause` | Carry on, or stop before the next step |
| `⏭ Run NEXT step` | Run the step marked `NEXT` in the log, then stop again |
| `Slow-mo` | off → 0.25s → 0.5s → 1s → 2s delay before each step |
| `⏹ Stop run` | Kills the run at the next step boundary. Needs two clicks |
| `⚙ More` | Breakpoint pattern, pause-on-fail toggle |
| `– Hide` | Shrink to a pill |

While a step is actually running, everything except Play/Pause greys out. That's partly so it's obvious
only pausing is on offer, and partly because anything clickable is something Selenium can collide with.

Stopping fails the current scenario. Add `--stop-on-failure` if you want the whole suite to give up.

### Driving it from the terminal

Handy when VNC is being unhelpful and you need to unfreeze something:

```bash
php admin/tool/behatcontrol/cli/control.php status
php admin/tool/behatcontrol/cli/control.php play
php admin/tool/behatcontrol/cli/control.php pause
php admin/tool/behatcontrol/cli/control.php next
php admin/tool/behatcontrol/cli/control.php speed=500
php admin/tool/behatcontrol/cli/control.php break='I log in as'
php admin/tool/behatcontrol/cli/control.php abort
```

These only steer a run that's already going. They can't switch the bar on.

### Ctrl+C and the vanishing browser

Not this plugin's fault, but you'll hit it more here because you'll be sitting on paused runs.

Ctrl+C kills PHP outright (no `pcntl` extension, no signal handler), so the WebDriver session is never
closed. If your Selenium node has one slot, the orphan blocks the next run completely: no browser opens,
and after 180s Behat tells you the server isn't running. The node clears it after 300s on its own, which
is why waiting five minutes "fixes" it.

To get the slot back now:

```bash
php admin/tool/behatcontrol/cli/control.php free-browser
```

Don't run that while a run is in progress — it'll close that run's browser too. To stop a run you're
watching, use `⏹` or `control.php abort`, which lets Behat shut the browser down properly.

## Uninstalling

Remove the plugin under _Site administration > Plugins > Plugins overview_, or just delete
`admin/tool/behatcontrol` from your Moodle folder. Then run `php admin/tool/behat/cli/init.php` again, for
the same versions-hash reason as installing.

No plugin data is left behind in the database. The only file it keeps is `behatcontrol.json`, in the folder
set as `$CFG->behat_dataroot` (parallel runs add their number, such as `behatcontrol1.json`). It is reset
on every run and can be deleted when no run is in progress.

## Known issues and limitations

- You can only pause between steps. A slow step (a long `wait_for_pending_js`, say) finishes first.
- Native `alert()` / `confirm()` dialogs stop WebDriver evaluating scripts, so the bar goes blind while
  one is open. Those steps run unpaused and it comes back afterwards.
- Faildump screenshots taken with the bar on will have it in the corner.
- The breakpoint box takes keyboard focus while you type in it, so set it while paused. The buttons never
  take focus, so they're safe to click whenever.
- Accessibility checks, such as `the page should meet accessibility standards`, can fail while the bar is
  on. They report the rule `aria-hidden-focus` for `div[data-behat-control="1"]`, which is the bar itself
  and not the page being tested. Run those scenarios with the bar off.
- The bar, the terminal script and the Behat messages are in English only and can't be translated yet.

## Development notes

- The code that draws and updates the bar around each step is wrapped in a try/catch, so an error in it
  doesn't fail your scenario. If the bar stops showing up, the run just carries on without it.
- The bar is the AMD module `amd/src/controlbar-lazy.js`, loaded into the page under test with
  `require()`, the way Moodle's own Behat steps run JavaScript. If you edit it, rebuild it with
  `npx grunt amd` and commit `amd/build` too; then purge caches, or work with `$CFG->cachejs = false`,
  or browsers keep the old bar.
- If you ever see `element click intercepted ... <div data-behat-control>`, the `pointer-events` rules in
  `controlbar-lazy.js` have regressed. The bar is meant to be invisible to clicks.

## License

**GNU General Public License v3.0 or later** (`GPL-3.0-or-later`) — the same licence as Moodle itself,
which is what Moodle requires of any plugin shared with the community. The full text is in
[LICENSE](LICENSE).

Author: David OC <davidherzlos@gmail.com>

This program is free software: you can redistribute it and/or modify it under the terms of the GNU
General Public License as published by the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even
the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public
License for more details.

You should have received a copy of the GNU General Public License along with this program. If not, see
<https://www.gnu.org/licenses/>.
