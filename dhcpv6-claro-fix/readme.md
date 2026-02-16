# Fix: OPNsense dpinger IPv6 bind address em Dual-WAN

## Problema

Em setups dual-WAN com IPv6, o OPNsense seleciona o endereço **SLAAC** (autoconf, /64) como source address do dpinger em vez do endereço **DHCPv6 IA_NA** (/128).

ISPs a cabo brasileiros (Claro/NET/Virtua) só roteiam tráfego de retorno para o endereço atribuído via DHCPv6. Isso faz com que o monitoramento de gateway IPv6 falhe com 100% packet loss, mesmo com conectividade funcionando.

## Causa raiz

A função `_interfaces_primary_address6()` em `/usr/local/etc/inc/interfaces.inc` seleciona endereços IPv6 por **lifetime**. O SLAAC tem lifetime maior (~30 dias) que o DHCPv6 (~1 dia), então é priorizado incorretamente.

O dpinger usa `interfaces_routed_address6()` para o bind address, que chama `_interfaces_primary_address6()`. Resultado: o dpinger faz bind no endereço SLAAC, os pacotes ICMP saem com source errado, e as respostas nunca voltam.

## Solução

Adicionar um primeiro pass na função `_interfaces_primary_address6()` que prioriza endereços /128 (DHCPv6 IA_NA) sobre /64 (SLAAC).

### Pré-requisitos

- O Monitor IP do gateway IPv6 deve ser um endereço **global** (ex: `2001:4860:4860::8888`), não link-local
- Se o monitor for link-local, o código usa outro branch (`interfaces_scoped_address6`) e o patch não se aplica

### Aplicar o patch

1. Fazer backup:

```bash
cp /usr/local/etc/inc/interfaces.inc /usr/local/etc/inc/interfaces.inc.bak
```

2. Criar o script de patch:

```bash
cat > /usr/local/sbin/patch_interfaces_dhcpv6.php << 'PATCH'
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
PATCH
```

3. Executar o patch:

```bash
php /usr/local/sbin/patch_interfaces_dhcpv6.php
```

4. Reiniciar o dpinger:

```bash
pluginctl -s dpinger restart
```

### Verificar

```bash
# Confirmar bind address correto (deve mostrar o endereço /128 do DHCPv6)
ps aux | grep dpinger | grep DHCP6

# Confirmar status online
/usr/local/opnsense/scripts/routes/gateway_status.php | python3 -m json.tool | grep -A8 "GATEWAY_NAME"
```

## Impacto

- **Interfaces com DHCPv6 IA_NA** (/128): dpinger usa o endereço DHCPv6 — corrigido
- **Interfaces só com SLAAC** (/64): sem endereço /128, cai no comportamento padrão — sem mudança
- **Interfaces PPPoE com SLAAC**: não afetadas, continuam funcionando normalmente

## Após updates do OPNsense

O arquivo `interfaces.inc` é sobrescrito em cada atualização. Reaplicar:

```bash
php /usr/local/sbin/patch_interfaces_dhcpv6.php
pluginctl -s dpinger restart
```

## Referências

- [Issue #6939 - dpinger binds to wrong IPv6 address](https://github.com/opnsense/core/issues/6939)
- [Issue #7400 - dpinger not starting on secondary IPv6 WAN](https://github.com/opnsense/core/issues/7400)
- [Forum - Gateway monitoring with multiple IPv6 WAN addresses](https://forum.opnsense.org/index.php?topic=39995.0)
