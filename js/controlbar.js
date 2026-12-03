// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Behat execution control bar.
 *
 * Injected into the page under test by behat_tool_behatcontrol on every step. Deliberately ES5, with
 * no dependencies, and built entirely inside a shadow root so that nothing here is reachable by the
 * XPath and CSS lookups that Moodle's own step definitions run against the document.
 *
 * The PHP side owns the state. This file only renders what it is told and queues the user's clicks in
 * localStorage, where they survive a page navigation until PHP drains them.
 *
 * The layout answers three questions for somebody who may never have seen Behat: what just happened,
 * what is about to happen, and what am I expected to do about it.
 *
 * @package    tool_behatcontrol
 * @copyright  2026 David OC <davidherzlos@gmail.com>
 * @author     David OC
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

(function () {
    'use strict';

    var VERSION = 6;
    var QUEUE_KEY = 'behatctrl.queue';
    var COLLAPSED_KEY = 'behatctrl.collapsed';
    var SPEEDS = [0, 250, 500, 1000, 2000];
    var SPEED_LABELS = ['off', '0.25s', '0.5s', '1s', '2s'];
    var STOP_ARMED_MS = 4000;
    var MIN_WIDTH = 760;
    var MAX_WIDTH = 1100;
    // Everything on a row that is not the step text: the tick, the number, the duration, the gaps
    // between them, the log's margins and its scrollbar.
    var ROW_CHROME = 150;

    if (window.__behatctrl && window.__behatctrl.version === VERSION) {
        return;
    }

    if (window.__behatctrl && window.__behatctrl.destroy) {
        try {
            window.__behatctrl.destroy();
        } catch (e) {
            // Nothing useful to do; the rebuild below is what matters.
        }
    }

    /** Everything the bar displays. Replaced wholesale by each sync() from PHP. */
    var view = {
        state: 'playing',
        speed: 0,
        pauseonfail: false,
        'break': '',
        stepindex: 0,
        totalsteps: 0,
        scenarionumber: 0,
        keyword: '',
        steptext: '',
        location: '',
        scenario: '',
        prevkeyword: '',
        prevtext: '',
        prevduration: 0,
        steps: [],
        result: '',
        resultmessage: '',
        runtime: 0
    };

    var memoryqueue = [];
    var settingsopen = false;
    var lastlogkey = null;
    var nexthover = false;
    var stoparmed = false;
    var stoptimer = null;
    var elements = {};

    // -----------------------------------------------------------------------------------------------
    // Command queue. localStorage so that a click made while the page is navigating is not lost.
    // -----------------------------------------------------------------------------------------------

    function storage() {
        try {
            return window.localStorage;
        } catch (e) {
            return null;
        }
    }

    function readQueue() {
        var store = storage();
        if (!store) {
            return memoryqueue.slice();
        }
        try {
            var raw = store.getItem(QUEUE_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Object.prototype.toString.call(parsed) === '[object Array]' ? parsed : [];
        } catch (e) {
            return memoryqueue.slice();
        }
    }

    function writeQueue(items) {
        var store = storage();
        if (!store) {
            memoryqueue = items;
            return;
        }
        try {
            store.setItem(QUEUE_KEY, JSON.stringify(items));
        } catch (e) {
            memoryqueue = items;
        }
    }

    function queueCommand(command) {
        var items = readQueue();
        items.push(command);
        writeQueue(items);

        // Echo the expected outcome locally so the bar reacts instantly, before PHP polls.
        if (command === 'play') {
            view.state = 'playing';
        } else if (command === 'pause') {
            view.state = 'paused';
        } else if (command === 'next') {
            view.state = 'step';
        } else if (command === 'abort') {
            view.state = 'aborted';
        }
        render();
    }

    function drainQueue() {
        var items = readQueue();
        writeQueue([]);
        memoryqueue = [];
        return items;
    }

    function collapsed() {
        var store = storage();
        try {
            return !!store && store.getItem(COLLAPSED_KEY) === '1';
        } catch (e) {
            return false;
        }
    }

    function setCollapsed(value) {
        var store = storage();
        try {
            if (store) {
                store.setItem(COLLAPSED_KEY, value ? '1' : '0');
            }
        } catch (e) {
            // Collapsing simply will not persist across navigations.
        }
        render();
    }

    // -----------------------------------------------------------------------------------------------
    // DOM.
    // -----------------------------------------------------------------------------------------------

    var STYLES = [
        // pointer-events: none is load-bearing, not cosmetic. Without it the bar is a hit-test target
        // covering the bottom of the viewport, and Selenium refuses to click page elements underneath
        // it: "element click intercepted ... Other element would receive the click: <div
        // data-behat-control>". Only the controls opt back in, and while steps are actually
        // executing only Play/Pause does, so the interceptable area is one small button.
        ':host { all: initial; pointer-events: none; }',
        '* { box-sizing: border-box; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }',
        'button, input, .pill, .log { pointer-events: auto; }',
        '.wrap.running button:not(.playpause), .wrap.running input { pointer-events: none; opacity: 0.4; }',
        // The log scrolls, which needs hit-testing, so it may only accept the pointer while paused --
        // exactly when Selenium is not clicking anything.
        '.wrap.running .log { pointer-events: none; }',
        '.wrap { position: fixed; left: 0; bottom: 0; z-index: 2147483647; width: fit-content;',
        '    min-width: min(760px, 96vw); max-width: min(1100px, 96vw);',
        '    background: rgba(24, 27, 31, 0.97); color: #e8eaed; border: 1px solid #3a4048;',
        '    border-left: 0; border-bottom: 0; border-radius: 0 10px 0 0; font-size: 12.5px;',
        '    line-height: 1.45; box-shadow: 0 -2px 16px rgba(0, 0, 0, 0.5); overflow: hidden; }',
        '.row { display: flex; align-items: center; gap: 8px; padding: 5px 10px; }',
        '.head { padding-bottom: 3px; }',
        '.spacer { flex: 1; }',
        '.badge { padding: 2px 8px; border-radius: 10px; font-weight: 700; font-size: 11px;',
        '    letter-spacing: 0.05em; white-space: nowrap; }',
        '.badge.playing, .badge.running { background: #1b5e20; color: #a5d6a7; }',
        '.badge.paused { background: #7e5109; color: #ffd28a; animation: pulse 1.6s ease-in-out infinite; }',
        '.badge.step { background: #0d47a1; color: #b3d1ff; }',
        '.badge.aborted { background: #7f1d1d; color: #ffb4b0; }',
        '@keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.5; } }',
        '.headline { font-weight: 600; }',
        '.meta { color: #9aa0a6; font-size: 11.5px; white-space: nowrap; font-variant-numeric: tabular-nums; }',
        '.progress { height: 5px; background: #2c3138; }',
        '.progress > div { height: 100%; width: 0; background: #8ab4f8; transition: width 0.2s ease; }',
        '.progress.paused > div { background: #f0a63a; }',
        '.progress.playing > div, .progress.running > div { background: #4caf50; }',
        '.progress.failed > div { background: #e53935; }',
        '.scenario { display: flex; align-items: baseline; gap: 8px; padding: 3px 10px 1px; }',
        '.scenario .label { color: #9aa0a6; font-size: 11px; text-transform: uppercase;',
        '    letter-spacing: 0.04em; white-space: nowrap; }',
        '.scenario .name { font-weight: 600; overflow: hidden; text-overflow: ellipsis;',
        '    white-space: nowrap; }',
        '.scenario .loc { color: #9aa0a6; font-size: 11px; white-space: nowrap; margin-left: auto; }',
        '.log { max-height: 132px; overflow-y: auto; margin: 2px 10px 4px; padding: 2px 0;',
        '    border-top: 1px solid #2c3138; border-bottom: 1px solid #2c3138; }',
        '.entry { display: flex; align-items: baseline; gap: 8px; padding: 1px 2px; border-radius: 4px; }',
        '.entry .mark { width: 12px; flex: 0 0 12px; text-align: center; font-size: 11px; }',
        '.entry .num { width: 22px; flex: 0 0 22px; text-align: right; color: #6b7280; font-size: 11px;',
        '    font-variant-numeric: tabular-nums; }',
        '.entry .body { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;',
        '    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }',
        '.entry .dur { color: #6b7280; font-size: 11px; font-variant-numeric: tabular-nums; }',
        '.entry.passed .mark { color: #81c995; }',
        '.entry.failed .mark, .entry.failed .body { color: #f28b82; }',
        '.entry.pending { background: rgba(138, 180, 248, 0.13); box-shadow: inset 3px 0 0 #8ab4f8; }',
        '.wrap.running .entry.pending { background: rgba(76, 175, 80, 0.12);',
        '    box-shadow: inset 3px 0 0 #4caf50; }',
        '.wrap.nexthover .entry.pending { outline: 1px solid #8ab4f8; outline-offset: -1px; }',
        '.chip { padding: 1px 6px; border-radius: 8px; font-size: 10px; font-weight: 700;',
        '    letter-spacing: 0.05em; background: #0d47a1; color: #b3d1ff; white-space: nowrap; }',
        '.wrap.running .chip { background: #1b5e20; color: #a5d6a7; }',
        '.entry.pending .mark { color: #8ab4f8; }',
        '.entry.pending .body { font-weight: 600; }',
        '.entry-msg { padding: 1px 2px 3px 44px; color: #f28b82; font-size: 11px; white-space: normal;',
        '    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }',
        '.log-empty { color: #9aa0a6; font-style: italic; padding: 3px 4px; font-size: 11.5px; }',
        '.ruler { position: absolute; visibility: hidden; white-space: pre; pointer-events: none;',
        '    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }',
        '.log::-webkit-scrollbar { width: 8px; }',
        '.log::-webkit-scrollbar-track { background: #22262b; }',
        '.log::-webkit-scrollbar-thumb { background: #454c55; border-radius: 4px; }',
        '.keyword { color: #8ab4f8; }',
        '.controls { border-top: 1px solid #2c3138; margin-top: 3px; padding-top: 6px; padding-bottom: 6px; }',
        'button { appearance: none; border: 1px solid #454c55; background: #272c33; color: #e8eaed;',
        '    font-size: 12px; padding: 4px 10px; border-radius: 5px; cursor: pointer; white-space: nowrap; }',
        'button:hover { background: #333a43; border-color: #5a6472; }',
        'button.primary { background: #2e7d32; border-color: #3c9740; font-weight: 600; }',
        'button.primary:hover { background: #388e3c; }',
        'button.danger { border-color: #6b3230; }',
        'button.danger:hover, button.danger.armed { background: #7f2622; border-color: #b03a34; color: #fff; }',
        'button.armed { font-weight: 700; }',
        'button.quiet { padding: 4px 8px; color: #9aa0a6; }',
        'input { background: #1f2429; border: 1px solid #454c55; color: #e8eaed; font-size: 12px;',
        '    padding: 4px 8px; border-radius: 5px; flex: 1; min-width: 160px; }',
        '.settings { border-top: 1px solid #2c3138; flex-wrap: wrap; }',
        '.hint { color: #9aa0a6; font-size: 11.5px; }',
        '.hidden { display: none; }',
        '.pill { position: fixed; left: 0; bottom: 0; z-index: 2147483647; background: rgba(24, 27, 31, 0.97);',
        '    color: #e8eaed; border: 1px solid #3a4048; border-left: 0; border-bottom: 0;',
        '    border-radius: 0 10px 0 0; padding: 4px 10px; font-size: 12px; cursor: pointer; }'
    ].join('\n');

    function button(label, title, classname, command) {
        var element = document.createElement('button');
        element.textContent = label;
        element.setAttribute('title', title);
        if (classname) {
            element.className = classname;
        }
        // Buttons must never take focus: steps that assert on or type into the focused element would
        // otherwise start failing the moment somebody touches the bar.
        element.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        element.addEventListener('click', function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (typeof command === 'function') {
                command();
            } else {
                queueCommand(command);
            }
        });
        return element;
    }

    function span(classname, text) {
        var element = document.createElement('span');
        if (classname) {
            element.className = classname;
        }
        if (text) {
            element.textContent = text;
        }
        return element;
    }

    var host = document.createElement('div');
    host.setAttribute('data-behat-control', '1');
    host.setAttribute('aria-hidden', 'true');
    // The inline "all: initial" would otherwise reset pointer-events back to auto and beat the :host
    // rule, making the host a click target again.
    host.style.cssText = 'all: initial; pointer-events: none;';

    var shadow = host.attachShadow({mode: 'open'});
    var style = document.createElement('style');
    style.textContent = STYLES;
    shadow.appendChild(style);

    elements.pill = document.createElement('div');
    elements.pill.className = 'pill';
    elements.pill.textContent = 'Show test controls ▸';
    elements.pill.addEventListener('mousedown', function (event) {
        event.preventDefault();
    });
    elements.pill.addEventListener('click', function () {
        setCollapsed(false);
    });
    shadow.appendChild(elements.pill);

    elements.wrap = document.createElement('div');
    elements.wrap.className = 'wrap';
    shadow.appendChild(elements.wrap);

    // Row 1: what is going on, and how far through we are.
    var head = document.createElement('div');
    head.className = 'row head';
    elements.badge = span('badge paused', 'PAUSED');
    elements.headline = span('headline', '');
    elements.meta = span('meta', '');
    head.appendChild(elements.badge);
    head.appendChild(elements.headline);
    head.appendChild(span('spacer'));
    head.appendChild(elements.meta);
    elements.wrap.appendChild(head);

    // Row 2: progress.
    elements.progress = document.createElement('div');
    elements.progress.className = 'progress';
    elements.progressfill = document.createElement('div');
    elements.progress.appendChild(elements.progressfill);
    elements.wrap.appendChild(elements.progress);

    // Row 3: which test this is.
    var scenariorow = document.createElement('div');
    scenariorow.className = 'scenario';
    elements.scenarioname = span('name', '');
    elements.location = span('loc', '');
    scenariorow.appendChild(span('label', 'Test:'));
    scenariorow.appendChild(elements.scenarioname);
    scenariorow.appendChild(elements.location);
    elements.wrap.appendChild(scenariorow);

    // Row 4: every step so far, with the pending one highlighted at the end.
    elements.log = document.createElement('div');
    elements.log.className = 'log';
    elements.wrap.appendChild(elements.log);

    // Measuring the text off-screen is the only container-independent way to size the panel: .log is a
    // scroll container, so its content width never propagates to the parent and CSS fit-content does
    // nothing. Measuring rendered rows instead would ratchet the width up and never let it shrink.
    elements.ruler = document.createElement('span');
    elements.ruler.className = 'ruler';
    elements.wrap.appendChild(elements.ruler);

    // Row 5: controls.
    var controls = document.createElement('div');
    controls.className = 'row controls';

    elements.playpause = button('▶ Play', 'Continue running the test', 'primary playpause', function () {
        queueCommand(view.state === 'playing' ? 'pause' : 'play');
    });
    elements.next_btn = button('⏭ Run NEXT step', 'Run only the step marked NEXT below, then pause again',
        '', 'next');
    // Hovering the button points at the row it is going to run.
    elements.next_btn.addEventListener('mouseenter', function () {
        nexthover = true;
        render();
    });
    elements.next_btn.addEventListener('mouseleave', function () {
        nexthover = false;
        render();
    });
    elements.speed = button('Slow-mo: off', 'Slow the test down so you can follow it', '', function () {
        var index = SPEEDS.indexOf(Number(view.speed));
        var speed = SPEEDS[(index + 1) % SPEEDS.length];
        view.speed = speed;
        queueCommand('speed:' + speed);
    });
    elements.stop = button('⏹ Stop run', 'Stop the whole test run', 'danger', function () {
        if (stoparmed) {
            stoparmed = false;
            if (stoptimer) {
                window.clearTimeout(stoptimer);
                stoptimer = null;
            }
            queueCommand('abort');
            return;
        }
        // Stopping throws away the run, so make it deliberate rather than one stray click.
        stoparmed = true;
        stoptimer = window.setTimeout(function () {
            stoparmed = false;
            render();
        }, STOP_ARMED_MS);
        render();
    });
    elements.settings = button('⚙ More', 'Breakpoints and failure behaviour', 'quiet', function () {
        settingsopen = !settingsopen;
        render();
    });
    elements.collapse = button('– Hide', 'Shrink to a small badge', 'quiet', function () {
        setCollapsed(true);
    });
    controls.appendChild(elements.playpause);
    controls.appendChild(elements.next_btn);
    controls.appendChild(elements.speed);
    controls.appendChild(elements.stop);
    controls.appendChild(elements.settings);
    controls.appendChild(elements.collapse);
    elements.wrap.appendChild(controls);

    // Row 6: settings, hidden by default.
    elements.settingsrow = document.createElement('div');
    elements.settingsrow.className = 'row settings hidden';
    elements.settingsrow.appendChild(span('hint', 'Pause at a step containing:'));
    elements.breakinput = document.createElement('input');
    elements.breakinput.setAttribute('type', 'text');
    elements.breakinput.setAttribute('placeholder', 'e.g. I press "Save changes"');
    elements.breakinput.addEventListener('keydown', function (event) {
        event.stopPropagation();
        if (event.key === 'Enter') {
            queueCommand('break:' + elements.breakinput.value);
        }
    });
    elements.settingsrow.appendChild(elements.breakinput);
    elements.settingsrow.appendChild(button('Set', 'Apply the breakpoint', '', function () {
        queueCommand('break:' + elements.breakinput.value);
    }));
    elements.settingsrow.appendChild(button('Clear', 'Remove the breakpoint', 'quiet', function () {
        elements.breakinput.value = '';
        queueCommand('break:');
    }));
    elements.pauseonfail = button('Pause if a step fails: off', 'Stop as soon as something breaks', '',
        function () {
            var value = !view.pauseonfail;
            view.pauseonfail = value;
            queueCommand('pauseonfail:' + (value ? '1' : ''));
        });
    elements.settingsrow.appendChild(elements.pauseonfail);
    elements.wrap.appendChild(elements.settingsrow);

    // Appended to <html> rather than <body> so the bar sits outside everything the tests look at.
    (document.documentElement || document.body).appendChild(host);

    // -----------------------------------------------------------------------------------------------
    // Rendering.
    // -----------------------------------------------------------------------------------------------

    var HEADLINES = {
        paused: 'Paused — waiting for you',
        playing: 'Running the test…',
        running: 'Running one step…',
        step: 'Running one step…',
        aborted: 'Stopping the run…'
    };

    function seconds(value) {
        var number = Number(value) || 0;
        if (number <= 0) {
            return '';
        }
        return number < 10 ? number.toFixed(number < 1 ? 2 : 1) + 's' : Math.round(number) + 's';
    }

    function setStep(target, keyword, text) {
        target.textContent = '';
        if (keyword) {
            target.appendChild(span('keyword', keyword + ' '));
        }
        target.appendChild(document.createTextNode(text || ''));
        target.setAttribute('title', ((keyword || '') + ' ' + (text || '')).trim());
    }

    function entry(classname, mark, number, keyword, text, duration) {
        var row = document.createElement('div');
        row.className = 'entry ' + classname;
        row.appendChild(span('mark', mark));
        row.appendChild(span('num', number ? String(number) : ''));
        var body = span('body');
        setStep(body, keyword, text);
        row.appendChild(body);
        row.appendChild(span('dur', duration ? seconds(duration) : ''));
        return row;
    }

    /**
     * Widen the panel only as far as the longest step in view actually needs.
     *
     * @param {Array} steps executed steps currently shown
     */
    function fitWidth(steps) {
        var texts = [];
        var i;
        for (i = 0; i < steps.length; i++) {
            texts.push(((steps[i].keyword || '') + ' ' + (steps[i].text || '')).trim());
        }
        if (view.steptext) {
            texts.push(((view.keyword || '') + ' ' + view.steptext).trim());
        }

        var widest = 0;
        for (i = 0; i < texts.length; i++) {
            elements.ruler.textContent = texts[i];
            widest = Math.max(widest, elements.ruler.offsetWidth);
        }

        var ceiling = Math.min(MAX_WIDTH, Math.round(window.innerWidth * 0.96));
        var wanted = Math.max(MIN_WIDTH, Math.min(ceiling, widest + ROW_CHROME));
        elements.wrap.style.width = wanted + 'px';
    }

    /**
     * Rebuild the step log.
     *
     * Skipped when nothing has changed: render() runs on every 200ms poll while paused, and rebuilding
     * forty rows five times a second would fight the user's scrolling for no reason.
     */
    function renderLog() {
        var steps = Object.prototype.toString.call(view.steps) === '[object Array]' ? view.steps : [];
        // The key has to cover the text as well as the count: two different logs of the same length
        // would otherwise be treated as unchanged and never redrawn or re-measured.
        var signature = [];
        for (var s = 0; s < steps.length; s++) {
            signature.push(steps[s].index + steps[s].result + (steps[s].text || '').length);
        }
        var key = [signature.join(','), view.stepindex, view.steptext, view.state].join('|');
        if (key === lastlogkey) {
            return;
        }
        lastlogkey = key;

        elements.log.textContent = '';

        if (!steps.length && !view.steptext) {
            elements.log.appendChild(span('log-empty', 'The test has not run any steps yet.'));
            return;
        }

        for (var i = 0; i < steps.length; i++) {
            var step = steps[i];
            var ok = step.result !== 'failed';
            elements.log.appendChild(entry(ok ? 'passed' : 'failed', ok ? '✓' : '✗', step.index,
                step.keyword, step.text, step.duration));

            // The reason for a failure belongs on screen, not in a tooltip nobody will hover.
            if (!ok && step.message) {
                var message = document.createElement('div');
                message.className = 'entry-msg';
                message.textContent = step.message;
                elements.log.appendChild(message);
            }
        }

        if (view.steptext) {
            var pending = entry('pending', '▸', view.stepindex, view.keyword, view.steptext, 0);
            var running = view.state === 'playing' || view.state === 'running';
            // Say outright that this row is the one waiting, in the column where the finished steps
            // show their duration.
            pending.replaceChild(span('chip', running ? 'RUNNING' : 'NEXT'), pending.lastChild);
            elements.log.appendChild(pending);
        }

        fitWidth(steps);

        // Keep the newest step in view.
        elements.log.scrollTop = elements.log.scrollHeight;
    }

    function render() {
        var iscollapsed = collapsed();
        var state = String(view.state || 'playing');
        var failed = view.result === 'failed';

        var classes = ['wrap'];
        if (iscollapsed) {
            classes.push('hidden');
        }
        // 'running' is what PHP reports for the one step executed by Next: the bar must stop being a
        // click target for its duration too, not just during continuous playback.
        if (state === 'playing' || state === 'running') {
            classes.push('running');
        }
        if (nexthover) {
            classes.push('nexthover');
        }
        elements.wrap.className = classes.join(' ');
        elements.pill.className = iscollapsed ? 'pill' : 'pill hidden';
        if (iscollapsed) {
            return;
        }

        elements.badge.className = 'badge ' + state;
        elements.badge.textContent = state === 'step' ? 'STEPPING' : state.toUpperCase();
        elements.headline.textContent = HEADLINES[state] || '';

        // How far along, in words that need no explaining.
        var meta = [];
        if (Number(view.scenarionumber) > 0) {
            meta.push('Test ' + view.scenarionumber);
        }
        if (Number(view.totalsteps) > 0) {
            meta.push('Step ' + view.stepindex + ' of ' + view.totalsteps);
        } else if (Number(view.stepindex) > 0) {
            meta.push('Step ' + view.stepindex);
        }
        if (seconds(view.runtime)) {
            meta.push(seconds(view.runtime));
        }
        elements.meta.textContent = meta.join('  ·  ');

        var fraction = Number(view.totalsteps) > 0
            ? Math.max(0, Math.min(1, (Number(view.stepindex) - 1) / Number(view.totalsteps)))
            : 0;
        elements.progress.className = 'progress ' + (failed ? 'failed' : state);
        elements.progressfill.style.width = (fraction * 100).toFixed(1) + '%';

        elements.scenarioname.textContent = view.scenario || '';
        elements.scenarioname.setAttribute('title', view.scenario || '');
        elements.location.textContent = view.location || '';

        renderLog();

        // Controls.
        elements.playpause.textContent = state === 'playing' ? '⏸ Pause' : '▶ Play';
        elements.playpause.setAttribute('title', state === 'playing'
            ? 'Pause before the next step'
            : 'Continue running the test');
        elements.speed.textContent = 'Slow-mo: ' + SPEED_LABELS[Math.max(0, SPEEDS.indexOf(Number(view.speed)))];
        elements.stop.textContent = stoparmed ? '⏹ Click again to stop' : '⏹ Stop run';
        elements.stop.className = stoparmed ? 'danger armed' : 'danger';
        elements.settingsrow.className = settingsopen ? 'row settings' : 'row settings hidden';
        elements.pauseonfail.textContent = 'Pause if a step fails: ' + (view.pauseonfail ? 'on' : 'off');
        if (document.activeElement !== host && elements.breakinput.value !== String(view['break'] || '')) {
            elements.breakinput.value = String(view['break'] || '');
        }
    }

    // -----------------------------------------------------------------------------------------------
    // PHP entry point.
    // -----------------------------------------------------------------------------------------------

    window.__behatctrl = {
        version: VERSION,

        /**
         * Push the current run state in, take the queued commands out.
         *
         * @param {Object} payload state and step information from the hooks
         * @return {Object} {commands: string[]}
         */
        sync: function (payload) {
            if (payload && payload.reset) {
                // First sync of a run: anything queued predates it and must not be replayed.
                drainQueue();
                delete payload.reset;
            }
            if (payload) {
                for (var key in payload) {
                    if (Object.prototype.hasOwnProperty.call(payload, key)) {
                        view[key] = payload[key];
                    }
                }
            }
            render();
            return {commands: drainQueue()};
        },

        destroy: function () {
            if (host && host.parentNode) {
                host.parentNode.removeChild(host);
            }
            delete window.__behatctrl;
        }
    };

    render();
}());
