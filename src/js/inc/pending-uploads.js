/**
 * Files upload while the user fills in the form (File field, Featured Image).
 * The form waits for them before it is sent: a file that is still on its way has
 * no attachment id yet and would be left out of the post without a word.
 */
import { FileStatus } from 'filepond';

const CHECK_INTERVAL = 250;

// FilePond instance => writes the ids of its files into the form
const ponds = new Map();
const requests = new Set();

/**
 * Watch a FilePond instance of a File field
 *
 * @param {object}   pond
 * @param {Function} save_ids writes the ids of the uploaded files into the form field
 */
export const track_pond = (pond, save_ids) => {
    ponds.set(pond, save_ids);
};

/**
 * Watch an upload request (Featured Image)
 *
 * @param {Promise} request
 * @return {Promise} the same request
 */
export const track_upload = (request) => {
    requests.add(request);
    const done = () => requests.delete(request);
    request.then(done, done);
    return request;
};

const ponds_of = (form) => [...ponds.keys()].filter((pond) => pond.element && form.contains(pond.element));

const files_of = (form) => ponds_of(form).flatMap((pond) => pond.getFiles());

/**
 * A file the user added has no server id until it is uploaded. Before the upload
 * starts FilePond reads the file and checks its type and size (INIT, LOADING, IDLE);
 * a file that failed (LOAD_ERROR, PROCESSING_ERROR) is not uploading any more.
 * The status is read on every call: FilePond fills FileStatus in when it starts.
 */
const is_uploading = (pond, file) => {
    if (file.serverId) {
        return false;
    }
    const waiting = [FileStatus.INIT, FileStatus.LOADING, FileStatus.PROCESSING_QUEUED, FileStatus.PROCESSING];
    // without instant upload an idle file waits for the user, not for the network
    return waiting.includes(file.status) || (file.status === FileStatus.IDLE && pond.instantUpload !== false);
};

/**
 * @param {HTMLFormElement} form
 * @return {boolean} true while a file of the form is uploading
 */
export const has_pending_uploads = (form) => requests.size > 0
    || ponds_of(form).some((pond) => pond.getFiles().some((file) => is_uploading(pond, file)));

/**
 * Wait until the files of the form are uploaded and their ids are in the form
 *
 * @param {HTMLFormElement} form
 * @return {Promise<boolean>} false when a file could not be uploaded (FilePond marks it in the field)
 */
export const wait_for_uploads = (form) => new Promise((resolve) => {
    const check = () => {
        if (has_pending_uploads(form)) {
            window.setTimeout(check, CHECK_INTERVAL);
            return;
        }
        // FilePond reports a finished upload a moment after the file has its id
        ponds_of(form).forEach((pond) => ponds.get(pond)?.());
        resolve(!files_of(form).some((file) => file.status === FileStatus.PROCESSING_ERROR));
    };
    check();
});
