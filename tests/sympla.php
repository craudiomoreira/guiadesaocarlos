<?php
/** Testes isolados do adaptador Sympla. Rodar com PHP CLI + mbstring, sem WordPress/banco/rede. */
declare(strict_types=1);
define('ABSPATH', __DIR__); define('GSC_EVENT','gsc_evento'); define('GSC_EVENT_CATEGORY','gsc_evento_cat'); define('GSC_IMP_PRIORITY',['Cultura']); define('MB_IN_BYTES',1048576);
class WP_Error { public function __construct(public string $code, public string $message='') {} public function get_error_message(): string{return $this->message;} }
function is_wp_error($v): bool{return $v instanceof WP_Error;}
function add_action(...$v):void{}
function wp_parse_url(string $v, int $part=-1){return parse_url($v,$part);}
function gsc_event_zone():DateTimeZone{return new DateTimeZone('America/Sao_Paulo');}
function sanitize_text_field($v):string{return trim(strip_tags((string)$v));}
function gsc_imp_norm(string $s):string{return strtolower(strtr($s,['ã'=>'a','á'=>'a','â'=>'a','ó'=>'o','ç'=>'c','São'=>'Sao']));}
function gsc_event_ready(array $e):bool{return $e['start'] && (!$e['end'] || $e['end'] >= $e['start']) && $e['place']!=='' && $e['organizer']!=='' && $e['source']!=='' && $e['link']!=='';}
function get_post_thumbnail_id($id):int{return (int)($GLOBALS['thumbnail']??0);}
function media_handle_sideload($file,$post,$title){$GLOBALS['last_temp']=$file['tmp_name'];return !empty($GLOBALS['media_error'])?new WP_Error('media'):99;}
function wp_tempnam($name){return tempnam(sys_get_temp_dir(),'gsc');}
function wp_delete_file($file):void{unlink($file);}
function update_post_meta($id,$key,$value):void{$GLOBALS['attachment_meta'][$key]=$value;}
function set_post_thumbnail($id,$image):bool{return empty($GLOBALS['thumbnail_error']);}
function current_user_can($v):bool{return $GLOBALS['allowed'];}
function add_option($key,$value,...$unused):bool{if(isset($GLOBALS['locks'][$key]))return false;$GLOBALS['locks'][$key]=$value;return true;}
function delete_option($key):void{unset($GLOBALS['locks'][$key]);}
function gsc_imp_identity_post($identity):int{foreach($GLOBALS['posts'] as $id=>$p)if(($p['meta_input']['_gsc_feed_identity']??'')===$identity)return $id;return 0;}
function get_posts($args):array{return array_keys($GLOBALS['manual']);}
function gsc_event_fields($id):array{return $GLOBALS['manual'][$id];}
function gsc_imp_robots_allows($url):bool{return $GLOBALS['robots'];}
function gsc_imp_agent():string{return 'GuiaSaoCarlosBot/1.0';}
function wp_safe_remote_get($url,$args){$GLOBALS['calls']++;$GLOBALS['http_args']=$args;return $GLOBALS['response'];}
function wp_remote_retrieve_response_code($r):int{return $r['code'];}
function wp_remote_retrieve_body($r):string{return $r['body'];}
function gsc_imp_category(...$v):string{return 'Outros';}
function gsc_imp_settings():array{return [];}
function esc_url($v):string{return htmlspecialchars($v,ENT_QUOTES);}
function wp_json_encode($v):string{return json_encode($v);}
function wp_slash($v){return $v;}
function wp_insert_post($p,$error){if($GLOBALS['save_error'])return new WP_Error('save');$id=count($GLOBALS['posts'])+1;$GLOBALS['posts'][$id]=$p;return $id;}
function gsc_save_event_meta($id,$e):void{$GLOBALS['saved'][$id]=$e;}
function gsc_imp_term_id($c):int{return 0;}
function wp_set_object_terms(...$v):void{}
require __DIR__.'/../wordpress/wp-content/plugins/guia-sc-agenda/sympla.php';
function check(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "OK $name\n";}
function code($v,string $code):bool{return is_wp_error($v)&&$v->code===$code;}
function page(array $e):string{return '<html><script id="__NEXT_DATA__" type="application/json">'.json_encode(['props'=>['pageProps'=>['hydrationData'=>['eventHydration'=>['event'=>$e]]]]]).'</script></html>';}
$base=['id'=>3645503,'name'=>'Evento de teste','published'=>true,'privateEvent'=>false,'visible'=>true,'isPreview'=>false,'cancelled'=>false,'eventType'=>'NORMAL','startDate'=>(new DateTimeImmutable('+7 days',gsc_event_zone()))->format('Y-m-d').' 19:00:00','endDate'=>(new DateTimeImmutable('+7 days',gsc_event_zone()))->format('Y-m-d').' 23:00:00','eventsAddress'=>['city'=>'São Carlos','state'=>'SP','name'=>'Local de teste'],'eventsHost'=>['name'=>'Organizador de teste']];
$url='https://www.sympla.com.br/evento/teste/3645503?utm_source=teste#ingressos';$source=gsc_sympla_url($url);
check(!is_wp_error($source)&&$source['url']==='https://www.sympla.com.br/evento/teste/3645503','remove rastreamento e fragmento');
foreach(['http://www.sympla.com.br/evento/a/1','https://sympla.com.br.evil.test/evento/a/1','https://www.sympla.com.br@127.0.0.1/evento/a/1','https://www.sympla.com.br:444/evento/a/1','https://www.sympla.com.br/eventos?s=sao','https://www.sympla.com.br/evento/a/%31'] as $bad)check(code(gsc_sympla_url($bad),'sympla_url'),'recusa URL '.$bad);
check(!is_wp_error(gsc_sympla_url('https://sympla.com.br/teste__3645503')),'aceita link legado');
check(!is_wp_error(gsc_sympla_parse(page($base),$source)),'extrai evento válido');
check(gsc_sympla_image_url('https://images.sympla.com.br/capa.jpg?x=2') === 'https://images.sympla.com.br/capa.jpg', 'aceita capa do CDN');
foreach (['http://images.sympla.com.br/x.jpg','https://evil.test/x.jpg','https://images.sympla.com.br/x.svg','https://images.sympla.com.br:443/x.jpg','https://a@images.sympla.com.br/x.jpg'] as $badImage) check(gsc_sympla_image_url($badImage) === '', 'recusa imagem externa ou insegura');
$GLOBALS['thumbnail']=17;check(gsc_sympla_cover(1,'https://images.sympla.com.br/x.jpg','Teste')===17, 'preserva capa já escolhida');$GLOBALS['thumbnail']=0;
check(code(gsc_sympla_cover(1,'https://evil.test/x.jpg','Teste'),'sympla_cover_url'),'recusa origem de capa antes da rede');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6mMAAAAAASUVORK5CYII=');
$GLOBALS['calls']=0;$GLOBALS['response']=['code'=>200,'body'=>$png];check(gsc_sympla_cover(1,'https://images.sympla.com.br/x.png','Capa de teste')===99&&!is_file($GLOBALS['last_temp']),'anexa imagem válida e limpa temporário');
check($GLOBALS['attachment_meta']['_wp_attachment_image_alt']==='Capa de teste','salva texto alternativo');
$GLOBALS['media_error']=true;check(code(gsc_sympla_cover(1,'https://images.sympla.com.br/x.png','Teste'),'sympla_cover_upload')&&!is_file($GLOBALS['last_temp']),'falha de mídia limpa temporário');$GLOBALS['media_error']=false;
$GLOBALS['thumbnail_error']=true;check(code(gsc_sympla_cover(1,'https://images.sympla.com.br/x.png','Teste'),'sympla_cover_attach'),'informa falha ao vincular capa');$GLOBALS['thumbnail_error']=false;

$GLOBALS['calls']=0;$GLOBALS['response']=['code'=>200,'body'=>'<html>não é imagem</html>'];check(code(gsc_sympla_cover(1,'https://images.sympla.com.br/x.jpg','Teste'),'sympla_cover_type'),'valida os bytes da capa');
$GLOBALS['response']=['code'=>200,'body'=>str_repeat('x',3*MB_IN_BYTES)];check(code(gsc_sympla_cover(1,'https://images.sympla.com.br/x.jpg','Teste'),'sympla_cover_size'),'limita tamanho de capa');

check(gsc_sympla_public_note('Importado da Sympla; confira as informações antes de aprovar.') === '', 'oculta aviso editorial legado');
check(gsc_sympla_public_note('Entrada gratuita; leve um documento.') === 'Entrada gratuita; leve um documento.', 'preserva observação pública útil');
check(gsc_sympla_parse(page($base),$source)['event']['note'] === '', 'instrução editorial não vira observação pública');
foreach([['eventsAddress',['city'=>'São Carlos','state'=>'SC','name'=>'Local'],'sympla_city'],['eventsAddress',['city'=>'Araraquara','state'=>'SP','name'=>'Local'],'sympla_city'],['privateEvent',true,'sympla_private'],['published',false,'sympla_private'],['visible',false,'sympla_private'],['eventType','ONLINE','sympla_private'],['cancelled',true,'sympla_canceled'],['startDate','2027-02-30 19:00:00','sympla_date'],['endDate','2000-01-01 19:00:00','sympla_date'],['id',99,'sympla_format'],['name','','sympla_missing']] as [$key,$value,$expected]){$e=$base;$e[$key]=$value;check(code(gsc_sympla_parse(page($e),$source),$expected),'recusa '.$key);}
check(code(gsc_sympla_parse('<script>alert(1)</script>',$source),'sympla_format'),'recusa estrutura ausente');
$e=$base;$e['startDate']='2000-01-01 19:00:00';$e['endDate']='2000-01-01 23:00:00';check(code(gsc_sympla_parse(page($e),$source),'sympla_date'),'recusa evento encerrado');
$GLOBALS['allowed']=false;check(code(gsc_sympla_import($url),'sympla_permission'),'visitante não pode importar');
$GLOBALS['allowed']=true;$GLOBALS['locks']=[];$GLOBALS['posts']=[];$GLOBALS['manual']=[];$GLOBALS['saved']=[];$GLOBALS['robots']=true;$GLOBALS['save_error']=false;$GLOBALS['calls']=0;$GLOBALS['response']=['code'=>200,'body'=>page($base)];
$result=gsc_sympla_import($url);check(!is_wp_error($result)&&$result['new']&&$GLOBALS['posts'][1]['post_status']==='pending','salva somente pendente');check($GLOBALS['saved'][1]['source']===$source['url']&&!str_contains($GLOBALS['posts'][1]['post_content'],'script'),'fonte limpa sem scripts');check($GLOBALS['http_args']['redirection']===0&&$GLOBALS['http_args']['limit_response_size']===2097152,'limites de rede e sem redirects');
$again=gsc_sympla_import('https://sympla.com.br/outro-slug__3645503');check(!$again['new']&&count($GLOBALS['posts'])===1&&$GLOBALS['calls']===1,'deduplica mesmo ID com slug diferente antes da rede');check(!$GLOBALS['locks'],'libera trava após sucesso');
$GLOBALS['posts']=[];$GLOBALS['manual']=[91=>['link'=>'https://www.sympla.com.br/antigo__3645503?foo=bar']];check(!gsc_sympla_import($url)['new'],'deduplica evento cadastrado manualmente');
$GLOBALS['manual']=[];$GLOBALS['locks']['gsc_sympla_lock_3645503']=time();check(code(gsc_sympla_import($url),'sympla_busy'),'trava impede importação concorrente');$GLOBALS['locks']=[];
$GLOBALS['robots']=false;check(code(gsc_sympla_import($url),'sympla_robots')&&!$GLOBALS['locks'],'recusa robots e libera trava');$GLOBALS['robots']=true;
$GLOBALS['response']=['code'=>302,'body'=>''];check(code(gsc_sympla_import($url),'sympla_http')&&!$GLOBALS['locks'],'recusa redirect');
$GLOBALS['response']=['code'=>200,'body'=>page($base)];$GLOBALS['save_error']=true;check(code(gsc_sympla_import($url),'sympla_save')&&!$GLOBALS['locks'],'falha de gravação libera trava');
echo "Testes Sympla concluídos.\n";

if (getenv('GSC_SYMPLA_HTML')) {
    $real = gsc_sympla_parse(file_get_contents(getenv('GSC_SYMPLA_HTML')), gsc_sympla_url('https://www.sympla.com.br/evento/the-black-parade-sao-carlos-sp/3645503'));
    check(!is_wp_error($real), 'pagina publica real da Sympla');
    echo json_encode(['title'=>$real['title'], 'local'=>$real['event']['place'], 'inicio'=>wp_date_for_test($real['event']['start'])],JSON_UNESCAPED_UNICODE)."\n";
}
function wp_date_for_test(int $stamp): string { return (new DateTimeImmutable('@'.$stamp))->setTimezone(gsc_event_zone())->format('d/m/Y H:i'); }
