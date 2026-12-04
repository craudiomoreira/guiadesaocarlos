<?php
/** Testes isolados da ação em massa; sem WordPress, rede ou banco. */
declare(strict_types=1);
define('ABSPATH',__DIR__);define('GSC_EVENT','gsc_evento');define('MINUTE_IN_SECONDS',60);
class WP_Error {}
function add_filter(...$args):void{} function add_action(...$args):void{}
function get_post_type_object($type){return (object)['cap'=>(object)['publish_posts'=>'publish_posts']];}
function current_user_can($cap,$id=0):bool{return $cap==='publish_posts'?$GLOBALS['can_publish']:!in_array($id,$GLOBALS['denied'],true);}
function check_admin_referer($action):void{if(!$GLOBALS['nonce'])throw new RuntimeException('nonce');$GLOBALS['nonce_action']=$action;}
function wp_die($message,...$args):never{throw new RuntimeException('permission');}
function absint($v):int{return abs((int)$v);}
function get_post_type($id):string{return $GLOBALS['posts'][$id]['type']??'';}
function get_post_status($id):string{return $GLOBALS['posts'][$id]['status']??'';}
function gsc_event_fields($id):array{return $GLOBALS['posts'][$id];}
function gsc_event_ready($e):bool{return $e['ready'];}
function wp_update_post($e,$returnError){$id=$e['ID'];$GLOBALS['writes'][]=$id;if($id===8)return new WP_Error;if($id!==9)$GLOBALS['posts'][$id]['status']='publish';return $id;}
function is_wp_error($v):bool{return $v instanceof WP_Error;}
function get_current_user_id():int{return 7;}
function set_transient($key,$v,$ttl):void{$GLOBALS['transients'][$key]=$v;}
function get_transient($key){return $GLOBALS['transients'][$key]??false;}
function delete_transient($key):void{unset($GLOBALS['transients'][$key]);}
function add_query_arg($k,$v,$url):string{return $url.'?'.$k.'='.$v;}
function get_current_screen(){return (object)['id'=>$GLOBALS['screen']];}
function esc_html($s):string{return htmlspecialchars($s,ENT_QUOTES);}
require __DIR__.'/../wordpress/wp-content/plugins/guia-sc-agenda/bulk-actions.php';
function check(bool $v,string $name):void{if(!$v)throw new RuntimeException($name);echo "OK $name\n";}
$GLOBALS['can_publish']=true;$GLOBALS['nonce']=true;$GLOBALS['denied']=[7];$GLOBALS['writes']=[];$GLOBALS['transients']=[];
foreach([1=>'pending',2=>'draft',3=>'publish',4=>'private',5=>'trash',6=>'pending',7=>'pending',8=>'pending',9=>'pending',10=>'future'] as $id=>$status)$GLOBALS['posts'][$id]=['type'=>GSC_EVENT,'status'=>$status,'ready'=>$id!==6];
$GLOBALS['posts'][11]=['type'=>'post','status'=>'draft','ready'=>true];
check(gsc_event_bulk_actions(['trash'=>'Lixeira'])['gsc_publish_events']==='Publicar selecionados','oferece ação sem remover as existentes');
check(gsc_event_bulk_publish('/admin','edit',[1])==='/admin'&&!$GLOBALS['writes'],'preserva outras ações');
$GLOBALS['can_publish']=false;check(!isset(gsc_event_bulk_actions([])['gsc_publish_events']),'oculta ação sem permissão');try{gsc_event_bulk_publish('/admin','gsc_publish_events',[1]);throw new Exception('não recusou');}catch(RuntimeException $e){check($e->getMessage()==='permission'&&!$GLOBALS['writes'],'bloqueia publicação sem permissão');}$GLOBALS['can_publish']=true;
$GLOBALS['nonce']=false;try{gsc_event_bulk_publish('/admin','gsc_publish_events',[1]);throw new Exception('não recusou');}catch(RuntimeException $e){check($e->getMessage()==='nonce'&&!$GLOBALS['writes'],'bloqueia nonce inválido');}$GLOBALS['nonce']=true;
$redirect=gsc_event_bulk_publish('/admin','gsc_publish_events',[1,1,2,3,4,5,6,7,8,9,10,11,0]);
check($GLOBALS['writes']===[1,2,8,9],'só tenta pendentes e rascunhos válidos, sem duplicar ID');
check(get_post_status(1)==='publish'&&get_post_status(2)==='publish','publica selecionados válidos');
check(get_post_status(4)==='private'&&get_post_status(5)==='trash'&&get_post_status(6)==='pending'&&get_post_status(10)==='future','preserva privados, lixeira, incompletos e agendados');
check($GLOBALS['transients']['gsc_event_bulk_7']===['published'=>2,'already'=>1,'invalid'=>4,'denied'=>3,'failed'=>2],'informa contagens de publicados, ignorados e falhas');
check(str_contains($redirect,'gsc_event_bulk=1')&&$GLOBALS['nonce_action']==='bulk-posts','redireciona usando nonce nativo');
$GLOBALS['screen']='outro';ob_start();gsc_event_bulk_notice();$html=ob_get_clean();check($html===''&&isset($GLOBALS['transients']['gsc_event_bulk_7']),'não mostra nem consome aviso em outra tela');
$GLOBALS['screen']='edit-gsc_evento';ob_start();gsc_event_bulk_notice();$html=ob_get_clean();check(str_contains($html,'Eventos publicados: 2')&&str_contains($html,'notice-warning')&&!isset($GLOBALS['transients']['gsc_event_bulk_7']),'aviso do resultado aparece uma vez para o usuário');
echo "Testes de publicação em massa concluídos.\n";
