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
 * Runs one course generation from a template, from the click on Generate to the finished course.
 *
 * @module     local_coursegen/local/courseai/template/run_generation
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {announceSession} from 'local_coursegen/local/courseai/template/session_name';
import Notification from 'core/notification';
import {startTemplateGeneration} from './repository';
import {pickedSpaceActivities, pickedSpaceChoices, pickedSpaceFiles, requestedUnits} from './state';
import {GenerationStopped, abortGenerationView, beginGenerationView, runGenerationStream} from './generation_stream';
import {usePreviewSession} from './preview';
import {resetImages, useImagesSession} from './images_panel';
import {reviewAndCreate} from './finish';
import {tellLicenseRefusal} from './generation_retry';
import {announceTemplate} from './thread';

/**
 * The visible text of a select's chosen option.
 *
 * @param {HTMLSelectElement|null} select
 * @returns {string}
 */
const selectedText = (select) => select?.options[select.selectedIndex]?.text || '';

/**
 * Generate the course from the picked template, with the input bar's own
 * values (prompt and syllabus) and the files of its spaces, and watch it happen.
 *
 * Nothing runs until the stream is opened: start_template_generation only
 * exports the template, attaches the syllabus and hands back the stream whose
 * consumption drives the run. The professor therefore sees each activity being
 * generated as it happens, instead of a spinner over a job nobody can see.
 *
 * @param {Object} tplState
 * @param {HTMLSelectElement|null} tplSelect
 * @param {HTMLElement} genBtn
 * @param {Object} state Page state.
 * @param {Object} host Holds the page's actions once they exist.
 */
export const runGeneration = async(tplState, tplSelect, genBtn, state, host) => {
    const templateId = parseInt(tplSelect?.value || '0', 10);
    if (!templateId) {
        return;
    }
    // The button doubles as the send button of the review's change request, so
    // a click while a run is on screen belongs to that review, not to a new run.
    if (document.body.classList.contains('cg-generating')) {
        return;
    }
    genBtn.disabled = true;
    const context = {
        template: selectedText(tplSelect),
        language: selectedText(document.getElementById('tplLangSelect')),
        syllabus: tplState.syllabusfilename || '',
        images: Boolean(tplState.generateimages),
        instruction: tplState.prompt || '',
    };
    let opened = false;
    try {
        // The page shows the generation from the click: sending the material to the AI can take a while.
        await beginGenerationView(context);
        opened = true;
        const started = await startTemplateGeneration(
            templateId,
            tplState.prompt || '',
            parseInt(tplState.syllabusdraftitemid || 0, 10) || 0,
            tplState.lang || '',
            Boolean(tplState.generateimages),
            requestedUnits(tplState),
            tplState.guidelineid || 0,
            pickedSpaceFiles(tplState),
            pickedSpaceActivities(tplState),
            pickedSpaceChoices(tplState)
        );
        if (started.summary) {
            await announceTemplate(JSON.parse(started.summary));
        }
        usePreviewSession(started.sessionid);
        resetImages();
        useImagesSession(started.sessionid);
        announceSession(started.sessionid);
        await runGenerationStream(
            started.streamurl,
            () => reviewAndCreate(host, state, tplState, started.sessionid),
            started.sessionid,
            context,
            true
        );
    } catch (e) {
        genBtn.disabled = false;
        // After an error the person was already offered to try again, and closed it: nothing more to say.
        if (!(e instanceof GenerationStopped)) {
            if (opened) {
                abortGenerationView('');
            }
            // A license with no credits left is said plainly; anything else keeps the error of the request.
            if (!await tellLicenseRefusal(e)) {
                Notification.exception(e);
            }
        }
    }
};

/**
 * Reopen a run that did not finish, where it was: paused, with Resume offered.
 *
 * Resuming opens the stream of the run again; the service tells the activities already written once more, so the
 * structure shows them done, and goes on from there.
 *
 * @param {Object} tplState The structure of the run's template, already loaded.
 * @param {HTMLElement} genBtn
 * @param {Object} state
 * @param {Object} host
 * @param {Object} session {id, streamurl, context}: what the page was given for the run.
 * @returns {Promise<void>}
 */
export const reopenGeneration = async(tplState, genBtn, state, host, session) => {
    if (genBtn) {
        genBtn.disabled = true;
    }
    const context = session.context || {};
    tplState.generateimages = Boolean(context.images);
    try {
        await beginGenerationView(context);
        usePreviewSession(session.id);
        useImagesSession(session.id);
        await runGenerationStream(
            session.streamurl,
            () => reviewAndCreate(host, state, tplState, session.id),
            session.id,
            context,
            true,
            true
        );
    } catch (e) {
        if (genBtn) {
            genBtn.disabled = false;
        }
        if (!(e instanceof GenerationStopped)) {
            abortGenerationView('');
            if (!await tellLicenseRefusal(e)) {
                Notification.exception(e);
            }
        }
    }
};
