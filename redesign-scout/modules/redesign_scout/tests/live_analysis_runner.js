const path = require('path');
const { PHP } = require('@php-wasm/universal');
const { loadNodeRuntime, useHostFilesystem } = require('@php-wasm/node');

(async () => {
    const project = path.resolve(__dirname, '../../..');
    const wasmBase = '/private/tmp/redesign-scout-php-wasm/node_modules/@php-wasm/node-8-3/asyncify';
    const php = new PHP(await loadNodeRuntime('8.3', {
        emscriptenOptions: {
            processId: 2,
            locateFile: (file) => path.isAbsolute(file) ? file : path.resolve(wasmBase, file),
        },
    }));
    useHostFilesystem(php);

    const modulePath = path.join(project, 'modules/redesign_scout').replaceAll('\\', '/');
    const code = `<?php
define('BASEPATH', __DIR__);
define('REDESIGN_SCOUT_MODULE_PATH', ${JSON.stringify(modulePath + '/')});
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSignalDetector.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutScorer.php';
$config = require REDESIGN_SCOUT_MODULE_PATH . 'config/redesign_scout.php';
class LiveNoProbeHttp { public function probe($url) { return ['ok' => true, 'status' => 200]; } }
$sites = [
 ['domain'=>'hvacgrandjunction.com','file'=>'/private/tmp/redesign-scout-live-sites/hvacgrandjunction.com.html','url'=>'https://hvacgrandjunction.com/','status'=>200,'ms'=>6025],
 ['domain'=>'comfortairgjco.com','file'=>'/private/tmp/redesign-scout-live-sites/comfortairgjco.com.html','url'=>'https://comfortairgjco.com/','status'=>200,'ms'=>535],
 ['domain'=>'koldyettigj.com','file'=>'/private/tmp/redesign-scout-live-sites/koldyettigj.com.html','url'=>'https://www.koldyettigj.com/','status'=>404,'ms'=>351],
 ['domain'=>'appliancedrgj.com','file'=>'/private/tmp/redesign-scout-live-sites/appliancedrgj.com.html','url'=>'https://www.appliancedrgj.com/hvac/','status'=>200,'ms'=>1044],
 ['domain'=>'heatrix.us','file'=>'/private/tmp/redesign-scout-live-sites/heatrix.us.html','url'=>'https://www.heatrix.us/','status'=>200,'ms'=>538],
 ['domain'=>'gjappliances.com','file'=>'/private/tmp/redesign-scout-live-sites/gjappliances.com.html','url'=>'https://www.gjappliances.com/','status'=>200,'ms'=>446],
];
$detector = new RedesignScoutSignalDetector(new LiveNoProbeHttp(), $config);
$scorer = new RedesignScoutScorer($config['scoring_weights']);
foreach ($sites as $site) {
 $html = file_get_contents($site['file']);
 if ($site['status'] >= 400) {
   echo json_encode(['domain'=>$site['domain'],'status'=>'failed','http_status'=>$site['status'],'reason'=>'Homepage returned HTTP '.$site['status']])."\\n";
   continue;
 }
 $analysis = $detector->analyze(['body'=>$html,'final_url'=>$site['url'],'status'=>$site['status'],'redirect_count'=>0,'response_time_ms'=>$site['ms'],'total_time_ms'=>$site['ms'],'response_size'=>strlen($html),'content_type'=>'text/html']);
 $scored = $scorer->score($analysis['signals']);
 $reasons = [];
 foreach ($analysis['signals'] as $signal) {
   $impact = $scored['impact_by_key'][$signal['key']] ?? 0;
   if ($impact > 0) $reasons[] = ['impact'=>$impact,'evidence'=>$signal['evidence']];
 }
 usort($reasons, function($a,$b){ return $b['impact'] <=> $a['impact']; });
 echo json_encode(['domain'=>$site['domain'],'status'=>'completed','site_name'=>$analysis['site_name'],'scores'=>$scored['scores'],'top_reasons'=>array_slice($reasons,0,6)])."\\n";
}`;
    const response = await php.runStream({ code });
    const stdout = await response.stdoutText;
    const stderr = await response.stderrText;
    if (stdout) process.stdout.write(stdout);
    if (stderr) process.stderr.write(stderr);
    process.exit(await response.exitCode);
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
