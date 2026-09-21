const path = require('path');
const { PHP } = require('@php-wasm/universal');
const { loadNodeRuntime, useHostFilesystem } = require('@php-wasm/node');

async function printResponse(response) {
    const stdout = await response.stdoutText;
    const stderr = await response.stderrText;
    if (stdout) process.stdout.write(stdout);
    if (stderr) process.stderr.write(stderr);
    return await response.exitCode;
}

(async () => {
    const project = path.resolve(__dirname, '../../..');
    const wasmBase = '/private/tmp/redesign-scout-php-wasm/node_modules/@php-wasm/node-8-3/asyncify';
    const php = new PHP(await loadNodeRuntime('8.3', {
        emscriptenOptions: {
            processId: 1,
            locateFile: (file) => path.isAbsolute(file) ? file : path.resolve(wasmBase, file),
        },
    }));

    useHostFilesystem(php);
    php.chdir(project);
    const response = await php.runStream({ scriptPath: 'modules/redesign_scout/tests/run.php' });
    const testCode = await printResponse(response);
    process.exit(testCode);
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
