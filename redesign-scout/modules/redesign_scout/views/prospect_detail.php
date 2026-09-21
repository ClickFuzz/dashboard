<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s"><div class="panel-body">
                    <a href="<?php echo admin_url('redesign_scout/prospects'); ?>" class="btn btn-default btn-xs pull-right">Back to prospects</a>
                    <h3 class="no-margin"><?php echo html_escape($prospect['site_name'] ?: $prospect['normalized_domain']); ?></h3>
                    <p><a href="<?php echo html_escape($prospect['canonical_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo html_escape($prospect['canonical_url']); ?></a></p>
                    <div class="row mtop20">
                        <?php foreach (['legacy_score' => 'Legacy / Age', 'mobile_score' => 'Mobile weakness', 'conversion_score' => 'Conversion weakness', 'technical_score' => 'Technical weakness'] as $field => $label) { ?>
                            <div class="col-md-2"><strong><?php echo html_escape($label); ?></strong><br><span class="font-medium"><?php echo (int) $prospect[$field]; ?>/100</span></div>
                        <?php } ?>
                        <div class="col-md-4"><strong>Rebuild Opportunity</strong><br><span style="font-size:28px"><?php echo (int) $prospect['opportunity_score']; ?>/100</span></div>
                    </div>
                    <div class="mtop20">
                        <?php echo form_open(admin_url('redesign_scout/recalculate_prospect/' . (int) $prospect['id']), ['class' => 'inline-block']); ?>
                        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                        <button type="submit" class="btn btn-default">Recalculate from stored signals</button>
                        <?php echo form_close(); ?>
                        <?php if ($prospect['scan_status'] === 'failed') { ?>
                            <?php echo form_open(admin_url('redesign_scout/retry_prospect/' . (int) $prospect['id']), ['class' => 'inline-block']); ?>
                            <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                            <button type="submit" class="btn btn-warning">Retry crawl</button>
                            <?php echo form_close(); ?>
                        <?php } ?>
                        <?php if (redesign_scout_can('delete') && $prospect['scan_status'] !== 'running') { ?>
                            <?php echo form_open(admin_url('redesign_scout/delete_prospect/' . (int) $prospect['id']), ['class' => 'inline-block']); ?>
                            <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                            <button type="submit" class="btn btn-danger" onclick="return confirm('Delete this prospect, its scans, signals, and discovery sources? This cannot be undone.');">Delete prospect</button>
                            <?php echo form_close(); ?>
                        <?php } ?>
                    </div>
                    <?php if ($prospect['last_failure_reason']) { ?><p class="text-danger mtop15"><?php echo html_escape($prospect['last_failure_reason']); ?></p><?php } ?>
                    <?php if ($scan) { ?>
                    <p class="text-muted mtop15">
                        Scan: <?php echo html_escape($scan['status']); ?> ·
                        HTTP <?php echo $scan['http_status'] !== null ? (int) $scan['http_status'] : '—'; ?> ·
                        <?php echo $scan['is_https'] ? 'HTTPS' : 'HTTP'; ?> ·
                        <?php echo (int) $scan['redirect_count']; ?> redirects ·
                        <?php echo $scan['response_time_ms'] !== null ? (int) $scan['response_time_ms'] . ' ms' : 'time unavailable'; ?> ·
                        <?php echo $scan['response_size'] !== null ? number_format((int) $scan['response_size']) . ' bytes' : 'size unavailable'; ?>
                    </p>
                    <?php } ?>
                </div></div>

                <div class="panel_s"><div class="panel-body">
                    <h4>Why this score</h4>
                    <ul>
                    <?php $hasReasons = false; foreach ($signals as $signal) { if ((int) $signal['score_impact'] <= 0) { continue; } $hasReasons = true; ?>
                        <li><strong>+<?php echo (int) $signal['score_impact']; ?> <?php echo html_escape(ucfirst($signal['category'])); ?>:</strong> <?php echo html_escape($signal['evidence']); ?></li>
                    <?php } ?>
                    <?php if (!$hasReasons) { ?><li>No scored weakness evidence is available.</li><?php } ?>
                    </ul>
                </div></div>

                <div class="panel_s"><div class="panel-body">
                    <h4>Raw signals</h4>
                    <div class="table-responsive"><table class="table table-striped">
                        <thead><tr><th>Category</th><th>Signal</th><th>Detected</th><th>Value</th><th>Evidence</th><th>Impact</th></tr></thead>
                        <tbody><?php foreach ($signals as $signal) { ?>
                            <tr><td><?php echo html_escape($signal['category']); ?></td><td><?php echo html_escape($signal['signal_key']); ?></td><td><?php echo $signal['detected'] ? 'Yes' : 'No'; ?></td><td><?php echo html_escape($signal['value_json'] ?: $signal['value_text']); ?></td><td><?php echo html_escape($signal['evidence']); ?></td><td><?php echo (int) $signal['score_impact']; ?></td></tr>
                        <?php } ?></tbody>
                    </table></div>
                </div></div>

                <div class="panel_s"><div class="panel-body">
                    <h4>Discovery sources</h4>
                    <div class="table-responsive"><table class="table table-striped">
                        <thead><tr><th>Found via</th><th>Provider</th><th>Search query</th><th>Page</th><th>Position</th><th>Copyright</th><th>Qualification</th><th>Original URL</th></tr></thead>
                        <tbody><?php foreach ($sources as $source) { ?>
                            <tr>
                                <td><?php echo html_escape($source['footprint_name'] ?: 'Normal search'); ?></td>
                                <td><?php echo html_escape($source['provider'] ?: '—'); ?></td>
                                <td><?php echo html_escape($source['query_text']); ?></td>
                                <td><?php echo (int) $source['result_page']; ?></td>
                                <td><?php echo (int) $source['organic_position']; ?></td>
                                <td><?php echo $source['copyright_year'] !== null ? (int) $source['copyright_year'] : 'Unknown'; ?></td>
                                <td><?php
                                    if (!$source['copyright_before']) {
                                        echo 'Not required';
                                    } elseif ($source['qualification_status'] === 'matches') {
                                        echo 'Matches: Before ' . (int) $source['copyright_before'];
                                    } elseif ($source['qualification_status'] === 'does_not_match') {
                                        echo 'Does not match: Before ' . (int) $source['copyright_before'];
                                    } else {
                                        echo 'Unknown: Before ' . (int) $source['copyright_before'];
                                    }
                                ?></td>
                                <td><?php echo html_escape($source['original_url']); ?></td>
                            </tr>
                        <?php } ?></tbody>
                    </table></div>
                </div></div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body></html>
