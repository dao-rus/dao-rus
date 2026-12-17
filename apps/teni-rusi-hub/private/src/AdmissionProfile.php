<?php
declare(strict_types=1);
namespace TeniRusi;

final class AdmissionProfile
{
    public const LABELS=['Город'=>'residence_name','Возраст'=>'age','Занятие'=>'occupation','О себе'=>'bio'];
    public const QUESTIONS=[
        'residence_name'=>'1/4. В каком городе или населённом пункте вы живёте?',
        'age'=>'2/4. Сколько вам полных лет? Напишите число.',
        'occupation'=>'3/4. Чем вы занимаетесь? Например, профессия, учёба, работа или другое занятие.',
        'bio'=>'4/4. Расскажите немного о себе в свободной форме. Если добавить нечего, напишите «—».',
    ];
    public static function next(array $data): ?string
    {
        foreach(self::QUESTIONS as $key=>$prompt)if(!array_key_exists($key,$data)||($key!=='bio'&&($data[$key]===null||$data[$key]==='')))return $key;
        return null;
    }
    public static function answer(string $field,string $value): mixed
    {
        $value=trim($value);
        if(!isset(self::QUESTIONS[$field])||!mb_check_encoding($value,'UTF-8')
            ||preg_match('/[\p{Cc}]/u',str_replace(["\r","\n","\t"],'',$value)))
            throw new \InvalidArgumentException('Введите ответ текстом.');
        if($field==='age'){
            if(!preg_match('/^[0-9]{1,3}$/D',$value)||(int)$value<1||(int)$value>120)
                throw new \InvalidArgumentException('Укажите возраст числом от 1 до 120.');
            return (int)$value;
        }
        if($field==='bio'){
            if($value==='—'||$value==='-')return '';
            if($value===''||mb_strlen($value)>1500)throw new \InvalidArgumentException('Напишите рассказ до 1500 знаков или «—».');
            return $value;
        }
        $value=preg_replace('/\s+/u',' ',$value)??'';
        if($value===''||$value==='—'||$value==='-'||mb_strlen($value)>($field==='residence_name'?200:255))
            throw new \InvalidArgumentException('Заполните поле коротким текстом.');
        return $value;
    }
    public static function preview(array $data): string
    {
        $lines=[];
        foreach(self::LABELS as $label=>$key)if(isset($data[$key])&&$data[$key]!=='')$lines[]=$label.': '.$data[$key];
        return implode("\n",$lines);
    }
}
