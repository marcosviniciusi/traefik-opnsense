<?php
$file = '/usr/local/etc/inc/interfaces.inc';
$content = file_get_contents($file);

$search = '    $lifetime = 0;';

$replace = '    $lifetime = 0;

    /* Prefer DHCPv6 IA_NA addresses (/128) over SLAAC (/64) for correct dpinger bind */
    if (!$link_local) {
        foreach (interfaces_addresses($interface, false, $ifconfig_details) as $addr) {
            if ($addr[\'family\'] != \'inet6\' || $addr[\'deprecated\'] || $addr[\'detached\'] || $addr[\'tentative\'] || $addr[\'alias\'] || $addr[\'scope\']) {
                continue;
            }
            if ($addr[\'bits\'] == 128) {
                $networkv6 = gen_subnetv6($addr[\'address\'], $addr[\'bits\']) . "/{$addr[\'bits\']}";
                $subnetbitsv6 = $addr[\'bits\'];
                $ifcfgipv6 = $addr[\'address\'];
                $devicev6 = $addr[\'name\'];
                return [ $ifcfgipv6, $networkv6, $subnetbitsv6, $devicev6 ];
            }
        }
    }';

$newcontent = preg_replace('/' . preg_quote($search, '/') . '/', $replace, $content, 1);

if ($newcontent !== $content) {
    file_put_contents($file, $newcontent);
    echo "Patch applied successfully.\n";
} else {
    echo "Pattern not found, patch NOT applied.\n";
}
