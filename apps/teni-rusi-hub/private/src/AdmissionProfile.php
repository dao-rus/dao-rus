<?php
declare(strict_types=1);
namespace TeniRusi;

final class AdmissionProfile
{
    public const LABELS=['Имя'=>'display_name','Город'=>'residence_name','Возраст'=>'age','Навыки'=>'occupation'];
    public const QUESTIONS=[
        'display_name'=>'Как вас зовут?',
        'residence_name'=>'В каком городе вы живёте?',
        'age'=>'Сколько вам лет?',
        'occupation'=>'Чем вы занимаетесь? Что умеете делать?',
    ];
    /** Asked last and only of those who apply to the DAO. Cannot be skipped; goes to «Приёмная», never to the profile. */
    public const REASON='reason';
    public const REASON_QUESTION='Почему вы хотите вступить в ДАО? Хватит нескольких фраз. Этот ответ прочтут только участники ДАО, в профиль он не попадёт.';
    private const REASON_MAX=1000;
    public static function question(string $field): string
    {
        return $field===self::REASON?self::REASON_QUESTION:self::QUESTIONS[$field];
    }
    public static function next(array $data): ?string
    {
        foreach(self::QUESTIONS as $key=>$prompt)if(!array_key_exists($key,$data))return $key;
        return isset($data[self::REASON])?null:self::REASON;
    }
    public static function answer(string $field,string $value): mixed
    {
        $value=trim($value);
        if($field===self::REASON){
            if(!mb_check_encoding($value,'UTF-8')||preg_match('/\p{L}{2}/u',$value)!==1
                ||in_array(mb_strtolower($value),['пропустить','не хочу','не скажу','не буду'],true))
                throw new \InvalidArgumentException('Без этого ответа заявку не отправить. Напишите, почему хотите вступить, или /skip, чтобы отменить её.');
            if(mb_strlen($value)>self::REASON_MAX)throw new \InvalidArgumentException('Слишком длинно: уложитесь в '.self::REASON_MAX.' символов.');
            return $value;
        }
        if(!isset(self::QUESTIONS[$field])||!mb_check_encoding($value,'UTF-8')
            ||preg_match('/[\p{Cc}]/u',str_replace(["\r","\n","\t"],'',$value)))
            throw new \InvalidArgumentException('Введите ответ текстом.');
        if(in_array(mb_strtolower($value),['—','-','пропустить','не хочу','не скажу','не буду'],true))return null;
        if($field==='age'){
            if(!preg_match('/^[0-9]{1,3}$/D',$value)||(int)$value<1||(int)$value>120)
                throw new \InvalidArgumentException('Укажите возраст числом от 1 до 120.');
            return (int)$value;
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
        if(isset($data[self::REASON]))$lines[]='Почему хочет вступить: '.$data[self::REASON];
        return implode("\n",$lines);
    }
}
