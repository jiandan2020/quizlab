<?php
declare(strict_types=1);
/** 章节自然排序（原 app/lib.php 拆分）。由 app/lib.php 统一加载，勿单独 require 顺序依赖。 */

/* 章节自然排序：导论/绪论在前，其次按章号数字（阿拉伯/中文数字），附录等无号在后 */
function cn_num($s){
    $d=['零'=>0,'〇'=>0,'一'=>1,'二'=>2,'两'=>2,'三'=>3,'四'=>4,'五'=>5,'六'=>6,'七'=>7,'八'=>8,'九'=>9];
    $u=['十'=>10,'百'=>100,'千'=>1000];
    $n=0;$cur=0;
    foreach(preg_split('//u',$s,-1,PREG_SPLIT_NO_EMPTY) as $ch){
        if(isset($d[$ch]))$cur=$d[$ch];
        elseif(isset($u[$ch])){$n+=($cur?:1)*$u[$ch];$cur=0;}
    }
    return $n+$cur;
}
function chapter_key($name){
    $name=trim((string)$name);
    if(preg_match('/^(导论|绪论|引言|前言|导言)/u',$name))return [0,0,$name];
    if(preg_match('/第\s*([0-9０-９]+)\s*[章节篇讲]/u',$name,$m))
        return [1,(int)strtr($m[1],['０'=>'0','１'=>'1','２'=>'2','３'=>'3','４'=>'4','５'=>'5','６'=>'6','７'=>'7','８'=>'8','９'=>'9']),$name];
    if(preg_match('/第\s*([零〇一二两三四五六七八九十百千]+)\s*[章节篇讲]/u',$name,$m))
        return [1,cn_num($m[1]),$name];
    if(preg_match('/^([0-9]+)(?:\.([0-9]+))?/u',$name,$m))
        return [1,(int)$m[1]*1000+(int)($m[2]??0),$name];
    if(preg_match('/([0-9]+)/u',$name,$m))return [1,(int)$m[1],$name];
    return [2,0,$name];
}
function sort_chapter_rows(&$rows,$subjectKey=null){
    usort($rows,function($a,$b)use($subjectKey){
        if($subjectKey){
            $sa=(int)($a[$subjectKey]??0);$sb=(int)($b[$subjectKey]??0);
            if($sa!==$sb)return $sa<=>$sb;
        }
        // 手工 sort 非零时优先尊重
        $oa=(int)($a['sort']??0);$ob=(int)($b['sort']??0);
        if($oa||$ob)return $oa<=>$ob;
        $ka=chapter_key($a['name']??'');$kb=chapter_key($b['name']??'');
        if($ka[0]!==$kb[0])return $ka[0]<=>$kb[0];
        if($ka[1]!==$kb[1])return $ka[1]<=>$kb[1];
        $c=strnatcasecmp($ka[2],$kb[2]);
        return $c?:((int)($a['id']??0)<=> (int)($b['id']??0));
    });
}
