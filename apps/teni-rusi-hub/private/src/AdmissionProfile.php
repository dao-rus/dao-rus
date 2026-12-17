<?php
declare(strict_types=1);
namespace TeniRusi;

final class AdmissionProfile
{
    public const LABELS=['Имя'=>'display_name','Возраст'=>'age','Город'=>'residence_name','Занятие'=>'occupation','О себе'=>'bio'];
    public static function parse(string $story): array
    {
        $story=trim($story);
        if($story===''||!mb_check_encoding($story,'UTF-8')||mb_strlen($story)>1500
            ||preg_match('/[\p{Cc}]/u',str_replace(["\r","\n","\t"],'',$story)))
            throw new \InvalidArgumentException('Напишите рассказ текстом, до 1500 знаков.');
        $fields=[];$bio=[];$structured=false;$inBio=false;
        foreach(preg_split('/\R/u',$story) as $line){
            if(preg_match('/^\s*(Имя|Возраст|Город|Занятие|О себе)\s*:\s*(.*)$/ui',$line,$m)){
                $label=mb_strtolower($m[1]);$key=null;
                foreach(self::LABELS as $name=>$field)if(mb_strtolower($name)===$label)$key=$field;
                $structured=true;$value=trim($m[2]);$inBio=$key==='bio';
                if($inBio){$bio[]=$value;continue;}
                if(array_key_exists($key,$fields))throw new \InvalidArgumentException('Каждое поле анкеты укажите один раз.');
                if($value===''||$value==='—'||$value==='-'){$fields[$key]=null;continue;}
                if($key==='age'){
                    if(!preg_match('/^[0-9]{1,3}$/D',$value)||(int)$value<1||(int)$value>120)
                        throw new \InvalidArgumentException('Возраст укажите числом от 1 до 120 или пропустите поле.');
                    $fields[$key]=(int)$value;
                }else{
                    $value=preg_replace('/\s+/u',' ',$value)??'';
                    if(mb_strlen($value)>($key==='residence_name'?200:255))throw new \InvalidArgumentException('Сократите длинное поле анкеты.');
                    $fields[$key]=$value;
                }
            }else{$bio[]=$line;}
        }
        $fields['bio']=$structured?trim(implode("\n",$bio)):$story;
        return array_filter($fields,static fn($v)=>$v!==null&&$v!=='');
    }
    public static function preview(array $data): string
    {
        $lines=[];
        foreach(self::LABELS as $label=>$key)if(isset($data[$key]))$lines[]=$label.': '.$data[$key];
        return $lines?implode("\n",$lines):'Поля не заполнены.';
    }
}
