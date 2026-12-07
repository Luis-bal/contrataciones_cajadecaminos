import { Component, input, output } from '@angular/core';
import { FormsModule } from '@angular/forms';

@Component({
  selector: 'app-local-login',
  standalone: true,
  imports: [FormsModule],
  styleUrl: './local-login.component.css',
  templateUrl: './local-login.component.html',
})
export class LocalLoginComponent {
  readonly loading = input(false);
  readonly error = input('');
  readonly credentials = output<{ username: string; password: string }>();
  username = '';
  password = '';

  submit(): void {
    this.credentials.emit({ username: this.username.trim(), password: this.password });
  }
}
