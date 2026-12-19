// Voice notes for the Chat: records the microphone as OGG/Opus mono, the format WhatsApp plays as a
// voice message. The encoder runs in a Web Worker (WebAssembly inlined in the worker file), loaded
// by URL so Vite ships it as its own asset.
import Recorder from 'opus-recorder';
import encoderPath from 'opus-recorder/dist/encoderWorker.min.js?url';
import './chat-images.js';

// How long the browser gets to open the microphone or to hand over the recording. Past it the
// recorder is given up (microphone released) so the composer never stays locked.
const TIMEOUT_MS = 10_000;

let current = null;

/**
 * Settles like `promise`, or rejects with a `TimeoutError` after `ms`.
 */
function withTimeout(promise, ms) {
    let timer;

    const timeout = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new DOMException('The recorder did not answer in time', 'TimeoutError')), ms);
    });

    return Promise.race([promise, timeout]).finally(() => clearTimeout(timer));
}

function release(recorder) {
    try {
        recorder.close();
    } catch {
        // already closed or never fully started: nothing left to release
    }
}

window.laraRecorder = {
    get recording() {
        return current !== null;
    },

    /**
     * Starts recording. Rejects with the browser's error (`NotAllowedError` when the microphone is
     * denied, `NotFoundError` when there is none or the browser cannot record), or with a
     * `TimeoutError` when the browser takes more than 10 seconds to open the microphone.
     */
    async start() {
        this.cancel();

        if (!Recorder.isRecordingSupported()) {
            throw new DOMException('Recording is not supported in this browser', 'NotFoundError');
        }

        const recorder = new Recorder({
            encoderPath,
            encoderSampleRate: 48000,
            numberOfChannels: 1,
            encoderApplication: 2048,
            streamPages: false,
        });

        current = recorder;

        const started = recorder.start().then(
            () => {
                if (current !== recorder) {
                    // cancelled (or timed out) while the browser was still asking for the microphone
                    try {
                        recorder.stop();
                    } catch {
                        // nothing to stop
                    }

                    release(recorder);
                }
            },
            (error) => {
                if (current === recorder) {
                    current = null;
                }

                release(recorder);

                throw error;
            },
        );

        try {
            await withTimeout(started, TIMEOUT_MS);
        } catch (error) {
            if (error?.name === 'TimeoutError' && current === recorder) {
                // a late start is stopped by the handler above, as it sees it is no longer current
                current = null;
                release(recorder);
            }

            throw error;
        }
    },

    /**
     * Stops recording and resolves with the whole recording as an `audio/ogg` file. Rejects with a
     * `TimeoutError`, microphone released, when the encoder does not deliver within 10 seconds.
     */
    stop() {
        const recorder = current;
        current = null;

        if (recorder === null) {
            return Promise.reject(new Error('Not recording'));
        }

        const recorded = new Promise((resolve) => {
            recorder.ondataavailable = (data) => {
                resolve(new File([data], 'audio.ogg', { type: 'audio/ogg' }));
                release(recorder);
            };
            recorder.stop();
        });

        return withTimeout(recorded, TIMEOUT_MS).catch((error) => {
            recorder.ondataavailable = () => {};
            release(recorder);

            throw error;
        });
    },

    /**
     * Discards the recording in progress, if any, and frees the microphone.
     */
    cancel() {
        const recorder = current;
        current = null;

        if (recorder === null) {
            return;
        }

        recorder.ondataavailable = () => release(recorder);

        try {
            recorder.stop();
        } catch {
            // never fully started: closing is all there is to do
            release(recorder);
        }
    },
};
