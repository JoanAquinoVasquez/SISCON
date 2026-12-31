import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './select';

interface OptionSelectProps {
  value: string;
  onValueChange: (value: string) => void;
  options: { value: string; label: string; disabled?: boolean }[];
  label: string;
  disabled?: boolean;
  id?: string;
  className?: string;
}

export function OptionSelect({ value, onValueChange, options, label, disabled, id, className }: OptionSelectProps) {
  // Radix reserves the empty string for clearing the selection.
  const emptyValue = '__empty_option__';
  return (
    <Select value={value || emptyValue} onValueChange={(next) => onValueChange(next === emptyValue ? '' : next)} disabled={disabled}>
      <SelectTrigger id={id} aria-label={label} className={`h-10 min-w-0 rounded-lg border-gray-300 bg-white text-sm [&>span:first-child]:truncate focus:ring-2 focus:ring-blue-500 ${className || ''}`}>
        <SelectValue />
      </SelectTrigger>
      <SelectContent>
        {options.map((option) => (
          <SelectItem key={option.value || emptyValue} value={option.value || emptyValue} disabled={option.disabled}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
