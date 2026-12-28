<?php
define('ABSPATH', __DIR__);
function add_filter($name,$cb) { $GLOBALS['hooks'][$name]=$cb; }
function add_action($name,$cb) { add_filter($name,$cb); }
function get_transient($key) { return false; }
function set_transient(...$args) {}
function home_url($path) { return 'https://guiadepocos.com.br'.$path; }
function add_query_arg($args,$url) { return $url.(str_contains($url,'?')?'&':'?').http_build_query($args); }
function esc_url($s) { return htmlspecialchars($s); }
require __DIR__.'/../wordpress/wp-content/plugins/guia-convida-qualidade/guia-convida-qualidade.php';
use function GuiaConvidaQualidade\conferir;
function check($ok) { if (!$ok) throw new Exception('Falha na linha '.debug_backtrace()[0]['line']); }
foreach (['oi.com.br','superig.com.br','brturbo.com.br'] as $d) check(conferir($d,fn()=>[])==='Serviço encerrado');
check(conferir('inválido', fn()=>[])==='Formato inválido');
check(conferir('teste.com',fn()=>false)==='DNS indisponível');
check(conferir('teste.com',fn()=>[])==='Sem MX explícito');
check(conferir('teste.com',fn()=>[['target'=>'.']])==='MX nulo');
check(conferir('teste.com',fn($d,$t)=>$t===DNS_MX?[['target'=>'mx.test']]:[])!=='OK');
check(conferir('bol.com.br',fn($d,$t)=>$t===DNS_MX?[['target'=>'mx.bol.com.br']]:[1])==='OK');
function gpn_convida_delivery_allowed(){return $GLOBALS['hooks']['is_email']('x@oi.com.br','x@oi.com.br');}
function gsc_convida_maps_candidate(){return $GLOBALS['hooks']['is_email']('x@oi.com.br','x@oi.com.br');}
check(!gpn_convida_delivery_allowed() && !gsc_convida_maps_candidate());
check($hooks['is_email']('x@oi.com.br','x@oi.com.br')==='x@oi.com.br');
function gsc_convida_maps_insert($s){ return $GLOBALS['hooks']['sanitize_post_meta__gsc_convida_draft_body']($s); }
$s="O Guia ajuda moradores a encontrar negócios e serviços da cidade. Gostaria de convidar vocês a criar um perfil para apresentar o trabalho de Loja e facilitar o contato dos clientes.\n\n[Cadastrar meu perfil no Guia São Carlos]";
check(str_contains(gsc_convida_maps_insert($s),'gratuito para Loja'));
check($hooks['sanitize_post_meta__gsc_convida_draft_body']($s)===$s);
function gsc_convida_send_invite($m){$GLOBALS['hooks']['phpmailer_init']($m);}
function gpn_convida_send_invite($m){$GLOBALS['hooks']['phpmailer_init']($m);}
foreach (['gsc'=>'https://guiadesaocarlos.com.br/?page_id=17','gpn'=>home_url('/cadastro/')] as $p=>$url) {
    $m=(object)['Body'=>'<a href="'.$url.'">Cadastrar</a><a href="optout">Sair</a>','AltBody'=>'Cadastro: '.$url];
    $hooks['phpmailer_init']($m);
    check(!str_contains($m->Body,'utm_'));
    ($p.'_convida_send_invite')($m);
    check(str_contains($m->Body,'utm_source=guia_convida') && str_contains($m->Body,'href="optout"') && str_contains($m->AltBody,'utm_campaign=perfil_gratis'));
}
echo "OK\n";
